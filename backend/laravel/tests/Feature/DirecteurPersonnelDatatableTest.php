<?php

namespace Tests\Feature;

use App\Models\Directeur;
use App\Models\Gestionnaire;
use App\Models\Hopital;
use App\Models\MedecinProfile;
use App\Models\Secretaire;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\RendezVousFixtures;
use Tests\Feature\Concerns\SessionAuth;
use Tests\TestCase;

class DirecteurPersonnelDatatableTest extends TestCase
{
    use RefreshDatabase;
    use RendezVousFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_filtre_par_role_ne_renvoie_que_ce_role(): void
    {
        $hopital = $this->makeHopital();
        $directeur = $this->makeDirecteur($hopital);
        $medecin = $this->makeMedecinIn($hopital);
        $this->makeGestionnaireIn($hopital);
        $this->makeSecretaireIn($hopital);

        SessionAuth::actingAs($directeur);

        $this->getJson('/api/directeur/personnel-datatable?role=medecin')
            ->assertOk()
            ->assertJsonPath('recordsTotal', 4)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $medecin->user_id)
            ->assertJsonPath('data.0.role', 'medecin');
    }

    public function test_sans_role_ou_role_hors_liste_renvoie_tout_le_personnel(): void
    {
        $hopital = $this->makeHopital();
        $directeur = $this->makeDirecteur($hopital);
        $this->makeMedecinIn($hopital);
        $this->makeGestionnaireIn($hopital);
        $this->makeSecretaireIn($hopital);

        SessionAuth::actingAs($directeur);

        $this->getJson('/api/directeur/personnel-datatable?role=')
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 4);

        $this->getJson('/api/directeur/personnel-datatable?role=admin')
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 4);
    }

    private function makeHopital(): Hopital
    {
        return Hopital::create([
            'name' => 'Clinique '.uniqid(),
            'adresse' => '1 rue du Test',
            'telephone' => '0100000000',
            'ville' => 'Paris',
        ]);
    }

    private function makeDirecteur(Hopital $hopital): User
    {
        $user = $this->makeUserWithRole('directeur');
        Directeur::create(['user_id' => $user->id, 'hopital_id' => $hopital->id, 'name' => 'Directeur']);

        return $user;
    }

    private function makeMedecinIn(Hopital $hopital): MedecinProfile
    {
        $user = $this->makeUserWithRole('medecin');

        return MedecinProfile::create(['user_id' => $user->id, 'hopital_id' => $hopital->id]);
    }

    private function makeGestionnaireIn(Hopital $hopital): void
    {
        $user = $this->makeUserWithRole('gestionnaire');
        Gestionnaire::create(['user_id' => $user->id, 'hopital_id' => $hopital->id, 'name' => 'Gestionnaire']);
    }

    private function makeSecretaireIn(Hopital $hopital): void
    {
        $user = $this->makeUserWithRole('secretaire');
        Secretaire::create(['user_id' => $user->id, 'hopital_id' => $hopital->id, 'name' => 'Secretaire']);
    }
}
