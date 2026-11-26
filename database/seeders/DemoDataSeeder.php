<?php

namespace Database\Seeders;

use App\Models\Fonction;
use App\Models\Message;
use App\Models\Personnel;
use App\Models\Projet;
use App\Models\Tache;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    private const PERSONNELS = [
        ['Ariel', 'Traore', 'Responsable produit', 'ariel.traore@sgp.ci'],
        ['Camille', 'Yao', 'Développeuse', 'camille.yao@sgp.ci'],
        ['Yohana', 'Waga', 'Designer UX/UI', 'yohana.waga@sgp.ci'],
        ['Melvine', 'Kouamé', 'Développeuse', 'melvine.kouame@sgp.ci'],
        ['Kouadio', 'N’Guessan', 'Analyste métier', 'kouadio.nguessan@sgp.ci'],
        ['Aïcha', 'Koné', 'Développeuse backend', 'aicha.kone@sgp.ci'],
        ['Mariam', 'Diabaté', 'Responsable qualité', 'mariam.diabate@sgp.ci'],
        ['Koffi', 'Kouassi', 'Administrateur système', 'koffi.kouassi@sgp.ci'],
        ['Aya', 'Bamba', 'Développeuse frontend', 'aya.bamba@sgp.ci'],
        ['Serge', 'Yao', 'Chef de projet', 'serge.yao@sgp.ci'],
        ['Nadia', 'Fofana', 'Designer UX/UI', 'nadia.fofana@sgp.ci'],
        ['Adama', 'Touré', 'Développeur mobile', 'adama.toure@sgp.ci'],
        ['Aminata', 'Ouattara', 'Analyste de données', 'aminata.ouattara@sgp.ci'],
        ['Jean-Marc', 'Koffi', 'Testeur logiciel', 'jeanmarc.koffi@sgp.ci'],
        ['Grâce', 'Aka', 'Développeuse full-stack', 'grace.aka@sgp.ci'],
        ['Franck', 'Dago', 'Expert DevOps', 'franck.dago@sgp.ci'],
        ['Sandrine', 'Gnahoré', 'Consultante fonctionnelle', 'sandrine.gnahore@sgp.ci'],
        ['Ismaël', 'Coulibaly', 'Chef de projet', 'ismael.coulibaly@sgp.ci'],
    ];

    private const PROJETS = [
        ['Portail des services citoyens', 'Refonte du guichet numérique pour faciliter les demandes, attestations et paiements en ligne.', 'en cours'],
        ['Application mobilité terrain', 'Application mobile hors ligne pour les équipes chargées des contrôles et interventions sur le terrain.', 'en cours'],
        ['Observatoire des indicateurs', 'Centralisation des données opérationnelles et création de tableaux de bord décisionnels.', 'en cours'],
        ['Modernisation du système d’information', 'Mise à niveau des applications métier et sécurisation des échanges inter-applicatifs.', 'en cours'],
        ['Extranet partenaires', 'Plateforme collaborative pour l’échange sécurisé de dossiers avec les organismes partenaires.', 'en cours'],
        ['Gestion électronique des documents', 'Dématérialisation des dossiers administratifs, avec classement, recherche et archivage.', 'terminé'],
        ['Plateforme d’assistance', 'Portail multicanal de prise en charge des demandes et suivi des incidents utilisateurs.', 'terminé'],
        ['Migration du patrimoine documentaire', 'Qualification, transformation et transfert des données vers la nouvelle plateforme documentaire.', 'en cours'],
        ['Planification des interventions', 'Optimisation de l’affectation des équipes techniques et du suivi des interventions.', 'annulé'],
        ['Tableau de pilotage directeur', 'Consolidation mensuelle des indicateurs financiers, opérationnels et qualité.', 'en cours'],
        ['Gestion du parc technique', 'Suivi du cycle de vie des équipements, des maintenances préventives et des pannes.', 'en cours', true],
    ];

    private const TACHES = [
        ['Cadrer les besoins', 'Recueillir les attentes des utilisateurs et valider le périmètre fonctionnel.'],
        ['Rédiger les spécifications', 'Décrire les parcours, les règles de gestion et les critères de validation.'],
        ['Préparer les maquettes', 'Proposer les écrans et vérifier leur cohérence avec les usages attendus.'],
        ['Développer le service', 'Implémenter les fonctionnalités prévues et documenter les choix techniques.'],
        ['Intégrer les données', 'Définir les échanges et contrôler la qualité des données intégrées.'],
        ['Tester les parcours', 'Vérifier les principaux scénarios et corriger les anomalies observées.'],
        ['Préparer le déploiement', 'Organiser la mise en production et définir les étapes de retour arrière.'],
        ['Présenter les résultats', 'Partager les livrables, recueillir les retours et formaliser les suites.'],
    ];

    private const MESSAGES = [
        'Le compte rendu du dernier atelier est disponible dans le dossier partagé. Merci de confirmer les points ouverts d’ici vendredi.',
        'Les critères d’acceptation ont été validés pour cette livraison. Le lot suivant pourra démarrer après la revue qualité.',
        'La démonstration est prévue jeudi matin. Les scénarios prioritaires sont ajoutés au plan de validation.',
        'Les tâches en cours ont été mises à jour. Nous ferons le point sur les risques, les dépendances et les échéances.',
    ];

    public function run(): void
    {
        $fonctionChef = Fonction::where('libelle', Fonction::CHEF_DE_PROJET)->firstOrFail();
        $fonctionMembre = Fonction::where('libelle', Fonction::MEMBRE)->firstOrFail();
        $personnels = $this->creerPersonnels();

        foreach (self::PROJETS as $index => $donneesProjet) {
            [$titre, $description, $statut] = $donneesProjet;
            $sansRetard = $donneesProjet[3] ?? false;
            $debut = now()->copy()->subMonths(($index % 6) + 1)->startOfMonth();
            $projet = Projet::updateOrCreate(
                ['titre' => $titre],
                [
                    'description' => $description,
                    'date_debut' => $debut->toDateString(),
                    'date_fin' => $debut->copy()->addMonths(4)->toDateString(),
                    'statut' => $statut,
                ]
            );

            $membres = $this->affecterMembres($projet, $personnels, $index, $fonctionChef->id, $fonctionMembre->id);
            $this->creerTaches($projet, $membres, $debut, $statut, $sansRetard);
            $this->creerMessages($projet, $membres);
        }
    }

    /**
     * @return list<Personnel>
     */
    private function creerPersonnels(): array
    {
        $personnels = [];

        foreach (self::PERSONNELS as $index => [$prenom, $nom, $poste, $email]) {
            $numero = $index + 1;
            $user = User::firstOrNew(['email' => $email]);
            $demoPassword = config('app.seed_demo.password');

            if (! $user->exists) {
                $user->forceFill([
                    'password' => $demoPassword ?? Str::random(48),
                    'role' => 'user',
                    'statut' => 'actif',
                    'must_change_password' => $demoPassword !== null,
                ]);
            } elseif ($demoPassword !== null) {
                $user->forceFill([
                    'password' => $demoPassword,
                    'must_change_password' => true,
                ]);
            }

            $user->forceFill(['name' => "$prenom $nom"])->save();

            $personnels[] = Personnel::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'nom' => $nom,
                    'prenom' => $prenom,
                    'matricule' => sprintf('MAT-%05d', $numero),
                    'poste' => $poste,
                ]
            );
        }

        return $personnels;
    }

    /**
     * @param  list<Personnel>  $personnels
     * @return list<Personnel>
     */
    private function affecterMembres(
        Projet $projet,
        array $personnels,
        int $index,
        int $fonctionChefId,
        int $fonctionMembreId
    ): array {
        $membres = [];
        $affectations = [];

        for ($offset = 0; $offset < 5; $offset++) {
            $personnel = $personnels[($index + $offset * 3) % count($personnels)];
            $membres[] = $personnel;
            $affectations[$personnel->id] = [
                'fonction_id' => $offset === 0 ? $fonctionChefId : $fonctionMembreId,
                'date_retrait' => null,
            ];
        }

        $projet->membres()->syncWithoutDetaching($affectations);

        return $membres;
    }

    /**
     * @param  list<Personnel>  $membres
     */
    private function creerTaches(
        Projet $projet,
        array $membres,
        $debut,
        string $statutProjet,
        bool $sansRetard = false
    ): void {
        $statuts = match ($statutProjet) {
            'terminé' => array_fill(0, count(self::TACHES), 'terminé'),
            'annulé' => ['terminé', 'terminé', 'annulé', 'annulé', 'annulé', 'annulé', 'annulé', 'annulé'],
            default => ['terminé', 'terminé', 'en cours', 'en cours', 'en cours', 'en cours', 'annulé', 'en cours'],
        };
        $priorites = ['haute', 'moyenne', 'basse'];

        Tache::withoutEvents(function () use ($projet, $membres, $debut, $statuts, $priorites, $sansRetard): void {
            foreach (self::TACHES as $index => [$titre, $description]) {
                $dateDebut = $sansRetard && $statuts[$index] === 'en cours'
                    ? now()->copy()->startOfDay()
                    : $debut->copy()->addDays($index * 5);
                $projet->taches()->updateOrCreate(
                    ['titre' => $titre],
                    [
                        'description' => $description,
                        'date_debut' => $dateDebut->toDateString(),
                        'date_echeance' => $dateDebut->copy()->addDays(12)->toDateString(),
                        'statut' => $statuts[$index],
                        'priorite' => $priorites[$index % count($priorites)],
                        'responsable_id' => $membres[$index % count($membres)]->id,
                    ]
                );
            }
        });
    }

    /**
     * @param  list<Personnel>  $membres
     */
    private function creerMessages(Projet $projet, array $membres): void
    {
        Message::withoutEvents(function () use ($projet, $membres): void {
            foreach (self::MESSAGES as $index => $contenu) {
                $userId = $membres[$index % count($membres)]->user_id;
                Message::firstOrCreate(
                    [
                        'projet_id' => $projet->id,
                        'user_id' => $userId,
                        'contenu' => $contenu,
                    ],
                    ['destinataire_id' => null]
                );
            }
        });
    }
}
