<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EtablissementChangement extends Model
{
    protected $table = 'etablissement_changements';

    protected $fillable = [
        'user_id',
        'user_nom',
        'user_email',
        'role',
        'ancien_hopital_id',
        'ancien_hopital_nom',
        'nouvel_hopital_id',
        'nouvel_hopital_nom',
        'superadmin_id',
        'superadmin_nom',
        'superadmin_email',
    ];
}
