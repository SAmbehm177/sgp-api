<?php

namespace App\Observers;

use App\Models\Projet;
use App\Models\User;
use App\Notifications\ProjetTermine;
use Illuminate\Support\Facades\Auth;

class ProjetObserver
{
    public function updated(Projet $projet): void
    {
        if (! $projet->wasChanged('statut') || $projet->statut !== 'terminé') {
            return;
        }

        $admins = User::where('role', 'admin')
            ->where('statut', 'actif');

        if (Auth::id() !== null) {
            $admins->where('id', '!=', Auth::id());
        }

        $admins
            ->get()
            ->each(fn (User $admin) => $admin->notify(new ProjetTermine($projet)));
    }
}
