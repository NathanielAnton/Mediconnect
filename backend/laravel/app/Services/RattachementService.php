<?php

namespace App\Services;

use App\Models\EtablissementChangement;
use App\Models\Hopital;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RattachementService
{
    public const CANAL_LOG = 'rattachements';

    /**
     * Rattache le profil à $nouvelId (null = indépendant) et historise le changement.
     * Renvoie null si l'utilisateur est déjà rattaché à cet établissement.
     */
    public function changer(User $cible, Model $profil, ?int $nouvelId, User $auteur): ?EtablissementChangement
    {
        $profil->loadMissing('hopital:id,name');
        $ancien = $profil->hopital;

        if ((int) $ancien?->id === (int) $nouvelId) {
            return null;
        }

        $nouveau = $nouvelId ? Hopital::findOrFail($nouvelId) : null;
        $role = $cible->getMainRoleAttribute();

        $changement = DB::transaction(function () use ($cible, $profil, $role, $ancien, $nouveau, $nouvelId, $auteur) {
            $profil->update(['hopital_id' => $nouvelId]);

            // Un médecin rattaché à un établissement masqué est masqué aussi (même règle que le masquage en cascade)
            if ($role === 'medecin' && $nouveau?->hide) {
                $cible->update(['hide' => true]);
            }

            return EtablissementChangement::create([
                'user_id' => $cible->id,
                'user_nom' => $cible->name,
                'user_email' => $cible->email,
                'role' => $role,
                'ancien_hopital_id' => $ancien?->id,
                'ancien_hopital_nom' => $ancien?->name,
                'nouvel_hopital_id' => $nouveau?->id,
                'nouvel_hopital_nom' => $nouveau?->name,
                'superadmin_id' => $auteur->id,
                'superadmin_nom' => $auteur->name,
                'superadmin_email' => $auteur->email,
            ]);
        });

        Log::channel(self::CANAL_LOG)->info('Changement d\'établissement', [
            'changement_id' => $changement->id,
            'user_id' => $changement->user_id,
            'user_email' => $changement->user_email,
            'role' => $changement->role,
            'ancien_hopital_id' => $changement->ancien_hopital_id,
            'ancien_hopital_nom' => $changement->ancien_hopital_nom,
            'nouvel_hopital_id' => $changement->nouvel_hopital_id,
            'nouvel_hopital_nom' => $changement->nouvel_hopital_nom,
            'superadmin_id' => $changement->superadmin_id,
            'superadmin_email' => $changement->superadmin_email,
        ]);

        return $changement;
    }
}
