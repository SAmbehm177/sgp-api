<?php

namespace App\Services;

use App\Models\Fonction;
use App\Models\Personnel;
use App\Models\Projet;
use App\Models\Tache;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Toutes les données du tableau de bord en un seul appel (GET /api/dashboard).
 *
 * Remplace la cascade de requêtes du front (stats + tâches + membres de chaque projet)
 * par un nombre fixe de requêtes SQL, quel que soit le nombre de projets.
 *
 * Les règles de visibilité sont celles des routes existantes :
 *  - administrateur : tous les projets et toutes les tâches ;
 *  - chef d'au moins un projet : ses projets, avec les tâches de tous ses projets ;
 *  - simple membre : ses projets, avec ses propres tâches (comme GET /mes-taches).
 */
class TableauDeBord
{
    /** Au-delà, la liste de tâches est tronquée (les agrégats restent exacts). */
    public const MAX_TACHES = 5000;

    /** Nombre de mois conservés dans la série mensuelle. */
    public const MAX_MOIS = 12;

    public function pour(User $user): array
    {
        $personnel = $user->personnel;
        $estAdmin = $user->estAdmin();

        $projets = $this->projets($user, $personnel);
        $ids = $projets->pluck('id');

        $chefFonctionIds = Fonction::where('libelle', Fonction::CHEF_DE_PROJET)->pluck('id');
        $gerables = $estAdmin
            ? $ids
            : $projets
                ->filter(fn (Projet $p) => $chefFonctionIds->contains($p->membresActifs->first()?->pivot->fonction_id))
                ->pluck('id');

        $tachesBase = $this->tachesVisibles($estAdmin, $personnel, $gerables, $ids);

        $taches = (clone $tachesBase)
            ->with(['responsable', 'projet:id,titre'])
            ->orderBy('date_echeance')
            ->orderBy('id')
            ->limit(self::MAX_TACHES + 1)
            ->get();
        $tronquees = $taches->count() > self::MAX_TACHES;

        return [
            'date' => now()->toDateString(),
            'projets' => $projets->values(),
            'stats' => (object) $this->statistiques($ids, $estAdmin ? $ids : $gerables),
            'taches' => $taches->take(self::MAX_TACHES)->values(),
            'taches_tronquees' => $tronquees,
            'membres' => (object) $this->membres($estAdmin ? collect() : $gerables),
            'fonctions' => Fonction::orderBy('id')->get(),
            'notifications_non_lues' => $user->unreadNotifications()->count(),
            'agregats' => [
                'global' => $this->repartition($tachesBase),
                'mensuel' => $this->serieMensuelle($tachesBase),
            ],
        ];
    }

    /** Projets visibles (non paginés), avec compteurs, chefs et, pour un membre, sa propre affectation. */
    private function projets(User $user, ?Personnel $personnel): Collection
    {
        $query = Projet::query()->avecCompteurs()->latest();

        if (! $user->estAdmin()) {
            $personnelId = $personnel?->id;

            $query
                ->whereHas('membresActifs', fn ($q) => $q->where('personnels.id', $personnelId))
                ->with(['membresActifs' => fn ($q) => $q->where('personnels.id', $personnelId)]);
        }

        $projets = $query->get();
        $chefs = Projet::chefsNoms($projets->pluck('id'));

        return $projets->each(fn (Projet $p) => $p->setAttribute('chefs_noms', $chefs[$p->id] ?? collect()));
    }

    private function tachesVisibles(bool $estAdmin, ?Personnel $personnel, Collection $gerables, Collection $ids): Builder
    {
        if ($estAdmin) {
            return Tache::query();
        }

        if ($gerables->isNotEmpty()) {
            return Tache::query()->whereIn('projet_id', $ids);
        }

        return Tache::query()->where('responsable_id', $personnel?->id ?? 0);
    }

    /**
     * Mêmes valeurs que Projet::statistiques(), pour tous les projets en quelques requêtes.
     * La charge par membre et la répartition par priorité ne concernent que les projets gérés.
     *
     * @return array<int, array<string, mixed>>
     */
    private function statistiques(Collection $ids, Collection $gerables): array
    {
        if ($ids->isEmpty()) {
            return [];
        }

        $aujourdhui = now()->toDateString();

        $parStatut = Tache::whereIn('projet_id', $ids)
            ->selectRaw('projet_id, statut, count(*) as total')
            ->groupBy('projet_id', 'statut')
            ->get()
            ->groupBy('projet_id');

        $enRetard = Tache::whereIn('projet_id', $ids)
            ->where('statut', 'en cours')
            ->whereDate('date_echeance', '<', $aujourdhui)
            ->selectRaw('projet_id, count(*) as total')
            ->groupBy('projet_id')
            ->pluck('total', 'projet_id');

        $priorites = $gerables->isEmpty() ? collect() : Tache::whereIn('projet_id', $gerables)
            ->selectRaw('projet_id, priorite, count(*) as total')
            ->groupBy('projet_id', 'priorite')
            ->get()
            ->groupBy('projet_id');

        $charges = $gerables->isEmpty() ? collect() : Tache::whereIn('taches.projet_id', $gerables)
            ->join('personnels', 'personnels.id', '=', 'taches.responsable_id')
            ->where('taches.statut', '!=', 'annulé')
            ->selectRaw(
                "taches.projet_id, personnels.id as personnel_id, personnels.prenom, personnels.nom,
                 count(*) as total,
                 sum(taches.statut = 'terminé') as terminees,
                 sum(taches.statut = 'en cours') as en_cours,
                 sum(taches.statut = 'en cours' and taches.date_echeance < ?) as en_retard",
                [$aujourdhui]
            )
            ->groupBy('taches.projet_id', 'personnels.id', 'personnels.prenom', 'personnels.nom')
            ->get()
            ->groupBy('projet_id');

        $resultat = [];
        foreach ($ids as $id) {
            $statuts = ($parStatut[$id] ?? collect())->pluck('total', 'statut');
            $total = (int) $statuts->sum();
            $terminees = (int) ($statuts['terminé'] ?? 0);
            $annulees = (int) ($statuts['annulé'] ?? 0);
            $actives = $total - $annulees;

            $stats = [
                'total_taches' => $total,
                'en_cours' => (int) ($statuts['en cours'] ?? 0),
                'terminees' => $terminees,
                'annulees' => $annulees,
                'en_retard' => (int) ($enRetard[$id] ?? 0),
                'taux_avancement' => $actives > 0 ? round($terminees / $actives * 100, 1) : 0,
            ];

            if ($gerables->contains($id)) {
                $stats['charge_par_membre'] = ($charges[$id] ?? collect())->map(fn ($c) => [
                    'personnel_id' => (int) $c->personnel_id,
                    'prenom' => $c->prenom,
                    'nom' => $c->nom,
                    'total' => (int) $c->total,
                    'terminees' => (int) $c->terminees,
                    'en_cours' => (int) $c->en_cours,
                    'en_retard' => (int) $c->en_retard,
                ])->values();
                $stats['par_priorite'] = ($priorites[$id] ?? collect())->pluck('total', 'priorite');
            }

            $resultat[$id] = $stats;
        }

        return $resultat;
    }

    /**
     * Équipe active des projets gérés : [projet_id => [personnel + pivot, ...]].
     *
     * @return array<int, Collection>
     */
    private function membres(Collection $projetIds): array
    {
        if ($projetIds->isEmpty()) {
            return [];
        }

        return Projet::whereIn('id', $projetIds)
            ->with('membresActifs')
            ->get()
            ->mapWithKeys(fn (Projet $p) => [$p->id => $p->membresActifs->values()])
            ->all();
    }

    /** Compteurs de tâches visibles ; les tâches en retard restent incluses dans « en cours ». */
    private function repartition(Builder $base): array
    {
        $parStatut = (clone $base)->selectRaw('statut, count(*) as total')->groupBy('statut')->pluck('total', 'statut');
        $enRetard = (clone $base)->where('statut', 'en cours')->whereDate('date_echeance', '<', now()->toDateString())->count();

        $termine = (int) ($parStatut['terminé'] ?? 0);
        $enCours = (int) ($parStatut['en cours'] ?? 0);
        $annule = (int) ($parStatut['annulé'] ?? 0);
        $actives = $termine + $enCours;

        return [
            'termine' => $termine,
            'en_cours' => $enCours,
            'en_retard' => $enRetard,
            'annule' => $annule,
            'actives' => $actives,
            'taux' => $actives > 0 ? (int) round($termine / $actives * 100) : 0,
        ];
    }

    /**
     * Tâches regroupées par mois d'échéance (annulées exclues), avec le taux cumulé de réalisation.
     * Mois sans tâche inclus entre le premier et le dernier ; on garde les MAX_MOIS derniers.
     *
     * @return list<array{mois: string, planifiees: int, realisees: int, taux_cumule: int}>
     */
    private function serieMensuelle(Builder $base): array
    {
        $parMois = [];

        (clone $base)
            ->where('statut', '!=', 'annulé')
            ->whereNotNull('date_echeance')
            ->selectRaw("date_echeance, count(*) as planifiees, sum(case when statut = 'terminé' then 1 else 0 end) as realisees")
            ->groupBy('date_echeance')
            ->get()
            ->each(function ($ligne) use (&$parMois) {
                $mois = Carbon::parse($ligne->date_echeance)->format('Y-m');
                $parMois[$mois]['planifiees'] = ($parMois[$mois]['planifiees'] ?? 0) + (int) $ligne->planifiees;
                $parMois[$mois]['realisees'] = ($parMois[$mois]['realisees'] ?? 0) + (int) $ligne->realisees;
            });

        if ($parMois === []) {
            return [];
        }

        ksort($parMois);
        $cles = array_keys($parMois);
        $courant = Carbon::createFromFormat('Y-m-d', $cles[0].'-01')->startOfMonth();
        $fin = Carbon::createFromFormat('Y-m-d', end($cles).'-01')->startOfMonth();

        $serie = [];
        $planifieesCumul = 0;
        $realiseesCumul = 0;

        while ($courant <= $fin) {
            $cle = $courant->format('Y-m');
            $planifiees = $parMois[$cle]['planifiees'] ?? 0;
            $realisees = $parMois[$cle]['realisees'] ?? 0;
            $planifieesCumul += $planifiees;
            $realiseesCumul += $realisees;

            $serie[] = [
                'mois' => $cle,
                'planifiees' => $planifiees,
                'realisees' => $realisees,
                'taux_cumule' => $planifieesCumul > 0 ? (int) round($realiseesCumul / $planifieesCumul * 100) : 0,
            ];
            $courant = $courant->copy()->addMonth();
        }

        return array_slice($serie, -self::MAX_MOIS);
    }
}
