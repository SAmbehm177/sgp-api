<?php

namespace App\Notifications;

use App\Models\Projet;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ProjetTermine extends Notification
{
    use Queueable;

    public function __construct(public Projet $projet) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'projet_termine',
            'projet_id' => $this->projet->id,
            'projet_titre' => $this->projet->titre,
            'message' => "Le projet « {$this->projet->titre} » est terminé.",
        ];
    }
}
