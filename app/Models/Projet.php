<?php

namespace App\Models;

use App\Observers\ProjetObserver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;

#[ObservedBy([ProjetObserver::class])]
class Projet extends Model
{
    protected $fillable = ['titre', 'description', 'date_debut', 'date_fin', 'statut'];

    protected function casts(): array
    {
        return ['date_debut' => 'date:Y-m-d', 'date_fin' => 'date:Y-m-d'];
    }

    public function membres(): BelongsToMany
    {
        return $this->belongsToMany(Personnel::class)
            ->withPivot('fonction_id', 'date_retrait')
            ->withTimestamps();
    }

    public function membresActifs(): BelongsToMany
    {
        return $this->membres()->wherePivotNull('date_retrait');
    }

    public function taches(): HasMany
    {
        return $this->hasMany(Tache::class);
    }

    public function scopeAvecCompteurs(Builder $query): Builder
    {
        return $query->withCount([
            'taches as taches_actives_count' => fn ($q) => $q->where('statut', '!=', 'annulé'),
            'taches as taches_en_cours_count' => fn ($q) => $q->where('statut', 'en cours'),
            'taches as taches_terminees_count' => fn ($q) => $q->where('statut', 'terminé'),
            'taches as taches_annulees_count' => fn ($q) => $q->where('statut', 'annulé'),
            'taches as taches_en_retard_count' => fn ($q) => $q
                ->where('statut', 'en cours')
                ->whereDate('date_echeance', '<', today()),
            'membresActifs as membres_count',
        ]);
    }

    public static function chefsNoms(Collection $projetIds): Collection
    {
        return DB::table('personnel_projet')
            ->join('personnels', 'personnels.id', '=', 'personnel_projet.personnel_id')
            ->join('fonctions', 'fonctions.id', '=', 'personnel_projet.fonction_id')
            ->whereIn('personnel_projet.projet_id', $projetIds)
            ->where('fonctions.libelle', Fonction::CHEF_DE_PROJET)
            ->whereNull('personnel_projet.date_retrait')
            ->orderBy('personnels.nom')
            ->get(['personnel_projet.projet_id', 'personnels.prenom', 'personnels.nom'])
            ->groupBy('projet_id')
            ->map(fn ($chefs) => $chefs->map(fn ($chef) => $chef->prenom.' '.$chef->nom)->values());
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function chefs()
    {
        $ids = Fonction::where('libelle', Fonction::CHEF_DE_PROJET)->pluck('id');

        return $this->membresActifs()->wherePivotIn('fonction_id', $ids);
    }

    public function statistiques(): array
    {
        $aujourdhui = now()->toDateString();

        $parStatut = $this->taches()
            ->selectRaw('statut, count(*) as total')
            ->groupBy('statut')
            ->pluck('total', 'statut');

        $total = (int) $parStatut->sum();
        $terminees = (int) ($parStatut['terminé'] ?? 0);
        $annulees = (int) ($parStatut['annulé'] ?? 0);
        $actives = $total - $annulees;

        $chargeParMembre = $this->taches()
            ->join('personnels', 'personnels.id', '=', 'taches.responsable_id')
            ->where('taches.statut', '!=', 'annulé')
->selectRaw(
    "taches.projet_id, personnels.id as personnel_id, personnels.prenom, personnels.nom,
     count(*) as total,
     sum(case when taches.statut = 'terminé' then 1 else 0 end) as terminees,
     sum(case when taches.statut = 'en cours' then 1 else 0 end) as en_cours,
     sum(case when taches.statut = 'en cours' and taches.date_echeance < ? then 1 else 0 end) as en_retard",
    [$aujourdhui]
)
            ->groupBy('personnels.id', 'personnels.prenom', 'personnels.nom')
            ->get();

        return [
            'total_taches' => $total,
            'en_cours' => (int) ($parStatut['en cours'] ?? 0),
            'terminees' => $terminees,
            'annulees' => $annulees,
            'en_retard' => $this->taches()
                ->where('statut', 'en cours')
                ->whereDate('date_echeance', '<', $aujourdhui)
                ->count(),
            'taux_avancement' => $actives > 0 ? round($terminees / $actives * 100, 1) : 0,
            'charge_par_membre' => $chargeParMembre,
                'par_priorite' => $this->taches()
                ->selectRaw('priorite, count(*) as total')
                ->groupBy('priorite')
                ->pluck('total', 'priorite'),
        ];
    }
}
