<?php

namespace App\Observers;

use App\Models\Projet;
use App\Models\User;
use App\Notifications\ProjetTermine;

class ProjetObserver
{
    public function updated(Projet $projet): void
    {
        if (! $projet->wasChanged('statut') || $projet->statut !== 'terminé') {
            return;
        }

        User::where('role', 'admin')
            ->where('statut', 'actif')
            ->get()
            ->each(fn (User $admin) => $admin->notify(new ProjetTermine($projet)));
    }
}
