<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('etablissement_changements', function (Blueprint $table) {
            $table->id();
            // Snapshots : l'historique reste lisible si un compte ou un établissement est supprimé
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_nom');
            $table->string('user_email');
            $table->string('role', 50);
            $table->foreignId('ancien_hopital_id')->nullable()->constrained('hopitals')->nullOnDelete();
            $table->string('ancien_hopital_nom')->nullable();
            $table->foreignId('nouvel_hopital_id')->nullable()->constrained('hopitals')->nullOnDelete();
            $table->string('nouvel_hopital_nom')->nullable();
            $table->foreignId('superadmin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('superadmin_nom');
            $table->string('superadmin_email');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('etablissement_changements');
    }
};
