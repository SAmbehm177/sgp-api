<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Personnel;
use App\Models\Projet;
use App\Models\Tache;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_is_complete_and_idempotent(): void
    {
        config(['app.seed_demo.password' => 'Sgp2026!']);

        $this->seed(DatabaseSeeder::class);

        $projets = Projet::whereHas('membres', fn ($query) => $query->where('matricule', 'like', 'MAT-%'));
        $this->assertSame(18, Personnel::where('matricule', 'like', 'MAT-%')->count());
        $this->assertSame(11, $projets->count());

        $projetIds = $projets->pluck('id');
        $this->assertSame(88, Tache::whereIn('projet_id', $projetIds)->count());
        $this->assertSame(44, Message::whereIn('projet_id', $projetIds)->count());
        $this->assertSame(5, Projet::findOrFail($projetIds->first())->membresActifs()->count());

        $projetEnProgression = Projet::where('titre', 'Gestion du parc technique')->firstOrFail();
        $this->assertSame(2, $projetEnProgression->taches()->where('statut', 'terminé')->count());
        $this->assertSame(5, $projetEnProgression->taches()->where('statut', 'en cours')->count());
        $this->assertSame(
            0,
            $projetEnProgression->taches()
                ->where('statut', 'en cours')
                ->whereDate('date_echeance', '<', today())
                ->count()
        );

        foreach ([
            ['MAT-00001', 'Ariel', 'Traore'],
            ['MAT-00002', 'Camille', 'Yao'],
            ['MAT-00003', 'Yohana', 'Waga'],
            ['MAT-00004', 'Melvine', 'Kouamé'],
        ] as [$matricule, $prenom, $nom]) {
            $personnel = Personnel::where('matricule', $matricule)->with('user')->firstOrFail();
            $this->assertSame($prenom, $personnel->prenom);
            $this->assertSame($nom, $personnel->nom);
            $this->assertSame("$prenom $nom", $personnel->user->name);
        }

        $this->assertTrue(password_verify(
            'Sgp2026!',
            Personnel::where('matricule', 'MAT-00001')->firstOrFail()->user->password
        ));
        $this->assertTrue(Personnel::where('matricule', 'MAT-00001')->firstOrFail()->user->must_change_password);

        Personnel::where('matricule', 'MAT-00001')->firstOrFail()->user->update(['name' => 'Ancien nom']);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(18, Personnel::where('matricule', 'like', 'MAT-%')->count());
        $this->assertSame(11, Projet::whereHas('membres', fn ($query) => $query->where('matricule', 'like', 'MAT-%'))->count());
        $this->assertSame(88, Tache::whereIn('projet_id', $projetIds)->count());
        $this->assertSame(44, Message::whereIn('projet_id', $projetIds)->count());
        $this->assertSame(
            'Ariel Traore',
            Personnel::where('matricule', 'MAT-00001')->firstOrFail()->user->fresh()->name
        );
        $this->postJson('/api/login', [
            'email' => 'ariel.traore@sgp.ci',
            'password' => 'Sgp2026!',
        ])->assertOk()->assertJsonPath('user.must_change_password', true);
    }
}
