<?php

namespace Tests\Feature;

use App\Models\Fonction;
use App\Models\Personnel;
use App\Models\Projet;
use App\Models\Tache;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TableauDeBordApiTest extends TestCase
{
    use RefreshDatabase;

    private Fonction $fonctionChef;

    private Fonction $fonctionMembre;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Les tests API nécessitent l’extension PHP pdo_sqlite.');
        }

        parent::setUp();

        Notification::fake();
        $this->fonctionChef = Fonction::create(['libelle' => Fonction::CHEF_DE_PROJET]);
        $this->fonctionMembre = Fonction::create(['libelle' => Fonction::MEMBRE]);
    }

    public function test_the_dashboard_requires_authentication(): void
    {
        $this->getJson('/api/dashboard')->assertUnauthorized();
    }

    public function test_a_user_with_a_provisional_password_cannot_load_the_dashboard(): void
    {
        $user = User::factory()->create(['role' => 'user', 'statut' => 'actif', 'must_change_password' => true]);

        Sanctum::actingAs($user);

        $this->getJson('/api/dashboard')->assertForbidden();
    }

    public function test_admin_gets_every_project_task_and_statistic(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'statut' => 'actif']);
        [$chef, $membre] = [$this->personnel('chef'), $this->personnel('membre')];

        $projetA = $this->projet('A', [$chef, $this->fonctionChef], [$membre, $this->fonctionMembre]);
        $projetB = $this->projet('B', [$chef, $this->fonctionChef]);
        $this->tache($projetA, $membre, '2030-01-10', 'terminé');
        $this->tache($projetA, $membre, now()->subDays(3)->toDateString(), 'en cours');
        $this->tache($projetB, $chef, '2030-02-10', 'annulé');

        Sanctum::actingAs($admin);

        $reponse = $this->getJson('/api/dashboard')->assertOk();

        $reponse->assertJsonCount(2, 'projets')
            ->assertJsonCount(3, 'taches')
            ->assertJsonPath('taches_tronquees', false)
            ->assertJsonPath('membres', [])
            ->assertJsonCount(2, 'fonctions');

        // Chaque projet : mêmes chiffres que la route /projets/{id}/stats
        foreach ([$projetA, $projetB] as $projet) {
            $attendu = $this->getJson('/api/projets/'.$projet->id.'/stats')->assertOk()->json();
            $obtenu = $reponse->json('stats.'.$projet->id);

            foreach (['total_taches', 'en_cours', 'terminees', 'annulees', 'en_retard', 'taux_avancement'] as $cle) {
                $this->assertEquals($attendu[$cle], $obtenu[$cle], "{$projet->titre} : {$cle}");
            }
            $this->assertSame(
                collect($attendu['charge_par_membre'])->pluck('personnel_id')->sort()->values()->all(),
                collect($obtenu['charge_par_membre'])->pluck('personnel_id')->sort()->values()->all()
            );
        }
    }

    public function test_a_project_lead_sees_the_tasks_of_all_their_projects_and_the_team_of_the_managed_ones(): void
    {
        $chef = $this->personnel('chef');
        $collegue = $this->personnel('collegue');
        $autre = $this->personnel('autre');

        $gere = $this->projet('Géré', [$chef, $this->fonctionChef], [$collegue, $this->fonctionMembre]);
        $participe = $this->projet('Participe', [$collegue, $this->fonctionChef], [$chef, $this->fonctionMembre]);
        $this->projet('Étranger', [$autre, $this->fonctionChef]);
        $this->tache($gere, $collegue, '2030-01-10', 'en cours');
        $this->tache($participe, $collegue, '2030-01-11', 'en cours');

        Sanctum::actingAs($chef->user);

        $reponse = $this->getJson('/api/dashboard')->assertOk();

        $reponse->assertJsonCount(2, 'projets')->assertJsonCount(2, 'taches');

        // Équipe uniquement pour le projet géré
        $this->assertSame([$gere->id], array_keys($reponse->json('membres')));
        $this->assertCount(2, $reponse->json('membres.'.$gere->id));

        // Charge par membre uniquement pour le projet géré
        $this->assertArrayHasKey('charge_par_membre', $reponse->json('stats.'.$gere->id));
        $this->assertArrayNotHasKey('charge_par_membre', $reponse->json('stats.'.$participe->id));
        $this->assertArrayNotHasKey('par_priorite', $reponse->json('stats.'.$participe->id));
    }

    public function test_a_simple_member_only_gets_their_own_tasks_and_no_management_details(): void
    {
        $membre = $this->personnel('membre');
        $collegue = $this->personnel('collegue');
        $projet = $this->projet('P', [$collegue, $this->fonctionChef], [$membre, $this->fonctionMembre]);
        $this->tache($projet, $membre, '2030-01-10', 'en cours');
        $this->tache($projet, $collegue, '2030-01-11', 'en cours');

        Sanctum::actingAs($membre->user);

        $reponse = $this->getJson('/api/dashboard')->assertOk();

        $reponse->assertJsonCount(1, 'taches')
            ->assertJsonPath('taches.0.responsable_id', $membre->id)
            ->assertJsonPath('membres', [])
            // sa propre affectation est jointe au projet, comme dans GET /projets
            ->assertJsonPath('projets.0.membres_actifs.0.pivot.fonction_id', $this->fonctionMembre->id)
            ->assertJsonPath('projets.0.chefs_noms.0', 'Alex collegue');

        $this->assertArrayNotHasKey('charge_par_membre', $reponse->json('stats.'.$projet->id));
        // Le total du projet reste visible : il ne dépend pas des tâches de l'utilisateur
        $this->assertSame(2, $reponse->json('stats.'.$projet->id.'.total_taches'));
    }

    public function test_aggregates_group_tasks_by_status_and_by_due_month(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'statut' => 'actif']);
        $membre = $this->personnel('membre');
        $projet = $this->projet('P', [$membre, $this->fonctionChef]);

        $this->tache($projet, $membre, '2030-01-10', 'terminé');
        $this->tache($projet, $membre, '2030-01-20', 'en cours');
        $this->tache($projet, $membre, '2030-02-01', 'annulé');          // ignorée par la série mensuelle
        $this->tache($projet, $membre, '2030-03-05', 'terminé');
        $this->tache($projet, $membre, now()->subWeek()->toDateString(), 'en cours'); // en retard

        Sanctum::actingAs($admin);

        $agregats = $this->getJson('/api/dashboard')->assertOk()->json('agregats');

        $this->assertSame(
            ['termine' => 2, 'en_cours' => 2, 'en_retard' => 1, 'annule' => 1, 'actives' => 4, 'taux' => 50],
            $agregats['global']
        );

        // Le cumul court depuis la première échéance (la tâche en retard d'il y a une semaine : 1 planifiée, 0 réalisée),
        // puis on ne garde que les 12 derniers mois.
        $this->assertLessThanOrEqual(12, count($agregats['mensuel']));
        $this->assertSame('2030-03', collect($agregats['mensuel'])->last()['mois']);

        $mensuel = collect($agregats['mensuel'])->keyBy('mois');
        $this->assertSame(['planifiees' => 2, 'realisees' => 1, 'taux_cumule' => 33], collect($mensuel['2030-01'])->except('mois')->all());
        // Février : seule une tâche annulée (ignorée) ; le mois existe quand même, avec un cumul inchangé
        $this->assertSame(['planifiees' => 0, 'realisees' => 0, 'taux_cumule' => 33], collect($mensuel['2030-02'])->except('mois')->all());
        $this->assertSame(['planifiees' => 1, 'realisees' => 1, 'taux_cumule' => 50], collect($mensuel['2030-03'])->except('mois')->all());
    }

    public function test_the_number_of_sql_queries_does_not_grow_with_the_number_of_projects(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'statut' => 'actif']);
        $chef = $this->personnel('chef');
        Sanctum::actingAs($admin);

        $compter = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/dashboard')->assertOk();
            $nombre = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $nombre;
        };

        $this->tache($this->projet('P1', [$chef, $this->fonctionChef]), $chef, '2030-01-10', 'en cours');
        // Premier appel « à blanc » : l'utilisateur de test garde ensuite sa relation `personnel` en mémoire
        $this->getJson('/api/dashboard')->assertOk();
        $avecUnProjet = $compter();

        foreach (range(2, 8) as $i) {
            $this->tache($this->projet("P{$i}", [$chef, $this->fonctionChef]), $chef, '2030-01-10', 'en cours');
        }
        $avecHuitProjets = $compter();

        $this->assertSame($avecUnProjet, $avecHuitProjets);
    }

    private function personnel(string $nom): Personnel
    {
        $user = User::factory()->create(['role' => 'user', 'statut' => 'actif']);

        return Personnel::create([
            'nom' => $nom,
            'prenom' => 'Alex',
            'matricule' => 'MAT-'.$user->id,
            'poste' => 'Poste',
            'user_id' => $user->id,
        ]);
    }

    /** @param array{0: Personnel, 1: Fonction} ...$affectations */
    private function projet(string $titre, array ...$affectations): Projet
    {
        $projet = Projet::create(['titre' => $titre, 'date_debut' => '2026-01-01', 'date_fin' => '2030-12-31']);

        foreach ($affectations as [$personnel, $fonction]) {
            $projet->membres()->attach($personnel->id, ['fonction_id' => $fonction->id]);
        }

        return $projet;
    }

    private function tache(Projet $projet, Personnel $responsable, string $echeance, string $statut): Tache
    {
        return Tache::create([
            'projet_id' => $projet->id,
            'responsable_id' => $responsable->id,
            'titre' => 'Tâche',
            'description' => 'Description',
            'date_debut' => '2026-01-01',
            'date_echeance' => $echeance,
            'statut' => $statut,
            'priorite' => 'moyenne',
        ]);
    }
}
