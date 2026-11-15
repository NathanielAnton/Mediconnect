<?php

namespace Tests\Feature;

use ArrayObject;
use App\Models\Directeur;
use App\Models\EtablissementChangement;
use App\Models\Gestionnaire;
use App\Models\Hopital;
use App\Models\Secretaire;
use App\Models\User;
use App\Services\RattachementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Concerns\RendezVousFixtures;
use Tests\Feature\Concerns\SessionAuth;
use Tests\TestCase;

class SuperAdminRattachementTest extends TestCase
{
    use RefreshDatabase;
    use RendezVousFixtures;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = $this->makeUserWithRole('super-admin');
        SessionAuth::actingAs($this->superAdmin);
    }

    public function test_medecin_peut_etre_transfere_dans_un_autre_etablissement(): void
    {
        $ancien = $this->makeHopital('Clinique Sud');
        $nouveau = $this->makeHopital('Clinique Nord');
        [$user, $profil] = $this->makeMedecin();
        $profil->update(['hopital_id' => $ancien->id]);

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => $nouveau->id])
            ->assertOk()
            ->assertJsonPath('user.etablissement.id', $nouveau->id)
            ->assertJsonPath('user.etablissement.name', 'Clinique Nord');

        $this->assertSame($nouveau->id, $profil->fresh()->hopital_id);
    }

    public function test_secretaire_peut_devenir_independant(): void
    {
        $hopital = $this->makeHopital('Clinique Sud');
        $user = $this->makeUserWithRole('secretaire');
        Secretaire::create(['user_id' => $user->id, 'hopital_id' => $hopital->id, 'name' => 'Secrétaire']);

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => null])
            ->assertOk()
            ->assertJsonPath('user.etablissement', null);

        $this->assertNull(Secretaire::where('user_id', $user->id)->value('hopital_id'));
    }

    public function test_gestionnaire_independant_peut_etre_rattache(): void
    {
        $hopital = $this->makeHopital('Clinique Sud');
        $user = $this->makeUserWithRole('gestionnaire');
        Gestionnaire::create(['user_id' => $user->id, 'hopital_id' => null, 'name' => 'Gestionnaire']);

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => $hopital->id])
            ->assertOk()
            ->assertJsonPath('user.etablissement.id', $hopital->id);

        $this->assertSame($hopital->id, Gestionnaire::where('user_id', $user->id)->value('hopital_id'));
    }

    public function test_directeur_peut_etre_transfere_mais_pas_devenir_independant(): void
    {
        $ancien = $this->makeHopital('Clinique Sud');
        $nouveau = $this->makeHopital('Clinique Nord');
        $user = $this->makeUserWithRole('directeur');
        Directeur::create(['user_id' => $user->id, 'hopital_id' => $ancien->id, 'name' => 'Directeur']);

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => null])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Un directeur doit rester rattaché à un établissement');
        $this->assertSame($ancien->id, Directeur::where('user_id', $user->id)->value('hopital_id'));

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => $nouveau->id])
            ->assertOk();
        $this->assertSame($nouveau->id, Directeur::where('user_id', $user->id)->value('hopital_id'));
    }

    public function test_utilisateur_sans_profil_d_etablissement_est_refuse(): void
    {
        $hopital = $this->makeHopital('Clinique Sud');
        $client = $this->makeUserWithRole('client');

        $this->putJson("/api/super-admin/users/{$client->id}/etablissement", ['hopital_id' => $hopital->id])
            ->assertUnprocessable();
    }

    public function test_hopital_inexistant_est_refuse(): void
    {
        [$user] = $this->makeMedecin();

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('hopital_id');
    }

    public function test_le_champ_hopital_id_est_obligatoire(): void
    {
        [$user] = $this->makeMedecin();

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('hopital_id');
    }

    public function test_medecin_transfere_vers_un_etablissement_masque_devient_masque(): void
    {
        $masque = $this->makeHopital('Clinique Masquée', true);
        [$user] = $this->makeMedecin();

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => $masque->id])
            ->assertOk()
            ->assertJsonPath('user.hide', true);

        $this->assertTrue(User::find($user->id)->hide);
    }

    public function test_seul_le_super_admin_peut_changer_un_etablissement(): void
    {
        $hopital = $this->makeHopital('Clinique Sud');
        [$user] = $this->makeMedecin();
        [$autre] = $this->makeMedecin();
        SessionAuth::actingAs($autre);

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => $hopital->id])
            ->assertForbidden();
    }

    public function test_la_liste_des_utilisateurs_indique_l_etablissement(): void
    {
        $hopital = $this->makeHopital('Clinique Sud');
        [$rattache, $profil] = $this->makeMedecin();
        $profil->update(['hopital_id' => $hopital->id]);
        [$independant] = $this->makeMedecin();

        $parId = collect($this->getJson('/api/super-admin/users')->assertOk()->json('users'))->keyBy('id');

        $this->assertSame(['id' => $hopital->id, 'name' => 'Clinique Sud'], $parId[$rattache->id]['etablissement']);
        $this->assertNull($parId[$independant->id]['etablissement']);
    }

    public function test_le_personnel_d_un_etablissement_liste_tous_les_roles_rattaches(): void
    {
        $hopital = $this->makeHopital('Clinique Sud');
        $autre = $this->makeHopital('Clinique Nord');

        [, $profil] = $this->makeMedecin();
        $profil->update(['hopital_id' => $hopital->id]);

        $secretaire = $this->makeUserWithRole('secretaire');
        Secretaire::create(['user_id' => $secretaire->id, 'hopital_id' => $hopital->id, 'name' => 'Secrétaire']);

        $directeur = $this->makeUserWithRole('directeur');
        Directeur::create(['user_id' => $directeur->id, 'hopital_id' => $hopital->id, 'name' => 'Directeur']);

        $gestionnaire = $this->makeUserWithRole('gestionnaire');
        Gestionnaire::create(['user_id' => $gestionnaire->id, 'hopital_id' => $autre->id, 'name' => 'Gestionnaire']);

        $personnel = $this->getJson("/api/super-admin/etablissements/{$hopital->id}/personnel")
            ->assertOk()
            ->assertJsonPath('hopital.name', 'Clinique Sud')
            ->json('personnel');

        $this->assertCount(3, $personnel);
        $this->assertSame(['directeur', 'medecin', 'secretaire'], collect($personnel)->pluck('role')->sort()->values()->all());
    }

    public function test_chaque_changement_d_etablissement_est_historise(): void
    {
        $ancien = $this->makeHopital('Clinique Sud');
        $nouveau = $this->makeHopital('Clinique Nord');
        [$user, $profil] = $this->makeMedecin();
        $profil->update(['hopital_id' => $ancien->id]);

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => $nouveau->id])
            ->assertOk();

        $this->assertDatabaseHas('etablissement_changements', [
            'user_id' => $user->id,
            'user_nom' => $user->name,
            'user_email' => $user->email,
            'role' => 'medecin',
            'ancien_hopital_id' => $ancien->id,
            'ancien_hopital_nom' => 'Clinique Sud',
            'nouvel_hopital_id' => $nouveau->id,
            'nouvel_hopital_nom' => 'Clinique Nord',
            'superadmin_id' => $this->superAdmin->id,
            'superadmin_nom' => $this->superAdmin->name,
            'superadmin_email' => $this->superAdmin->email,
        ]);
    }

    public function test_le_passage_en_independant_puis_le_rattachement_sont_historises_dans_l_ordre(): void
    {
        $hopital = $this->makeHopital('Clinique Sud');
        $user = $this->makeUserWithRole('secretaire');
        Secretaire::create(['user_id' => $user->id, 'hopital_id' => null, 'name' => 'Secrétaire']);

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => $hopital->id])->assertOk();
        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => null])->assertOk();

        $historique = EtablissementChangement::where('user_id', $user->id)->orderBy('id')->get();

        $this->assertCount(2, $historique);
        $this->assertNull($historique[0]->ancien_hopital_id);
        $this->assertEquals($hopital->id, $historique[0]->nouvel_hopital_id);
        $this->assertEquals($hopital->id, $historique[1]->ancien_hopital_id);
        $this->assertNull($historique[1]->nouvel_hopital_id);
        $this->assertNull($historique[1]->nouvel_hopital_nom);
    }

    public function test_aucun_historique_si_l_utilisateur_reste_dans_le_meme_etablissement(): void
    {
        $hopital = $this->makeHopital('Clinique Sud');
        [$user, $profil] = $this->makeMedecin();
        $profil->update(['hopital_id' => $hopital->id]);

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => $hopital->id])
            ->assertOk()
            ->assertJsonPath('message', 'Aucun changement : l\'utilisateur est déjà rattaché à cet établissement');

        $this->assertDatabaseCount('etablissement_changements', 0);
    }

    public function test_un_changement_refuse_n_est_pas_historise(): void
    {
        $hopital = $this->makeHopital('Clinique Sud');
        $user = $this->makeUserWithRole('directeur');
        Directeur::create(['user_id' => $user->id, 'hopital_id' => $hopital->id, 'name' => 'Directeur']);

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => null])
            ->assertUnprocessable();

        $this->assertDatabaseCount('etablissement_changements', 0);
    }

    public function test_l_historique_reste_lisible_apres_suppression_du_compte(): void
    {
        $hopital = $this->makeHopital('Clinique Sud');
        [$user] = $this->makeMedecin();
        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => $hopital->id])->assertOk();
        $nom = $user->name;

        $user->delete();

        $this->assertDatabaseHas('etablissement_changements', [
            'user_id' => null,
            'user_nom' => $nom,
            'nouvel_hopital_nom' => 'Clinique Sud',
        ]);
    }

    public function test_chaque_changement_est_journalise_dans_le_canal_rattachements(): void
    {
        $hopital = $this->makeHopital('Clinique Sud');
        [$user] = $this->makeMedecin();
        $journal = $this->espionnerJournal();

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => $hopital->id])->assertOk();

        $this->assertCount(1, $journal);
        $this->assertSame('info', $journal[0]['niveau']);
        $this->assertSame('Changement d\'établissement', $journal[0]['message']);
        $this->assertEquals($user->id, $journal[0]['contexte']['user_id']);
        $this->assertNull($journal[0]['contexte']['ancien_hopital_id']);
        $this->assertEquals($hopital->id, $journal[0]['contexte']['nouvel_hopital_id']);
        $this->assertEquals($this->superAdmin->id, $journal[0]['contexte']['superadmin_id']);
    }

    public function test_un_changement_sans_effet_n_est_pas_journalise(): void
    {
        $hopital = $this->makeHopital('Clinique Sud');
        [$user, $profil] = $this->makeMedecin();
        $profil->update(['hopital_id' => $hopital->id]);
        $journal = $this->espionnerJournal();

        $this->putJson("/api/super-admin/users/{$user->id}/etablissement", ['hopital_id' => $hopital->id])->assertOk();

        $this->assertCount(0, $journal);
    }

    // Journal dédié aux rattachements : chaque ligne écrite est enregistrée, sans fichier.
    private function espionnerJournal(): ArrayObject
    {
        $entrees = new ArrayObject();
        $canal = new class ($entrees) {
            public function __construct(private ArrayObject $entrees)
            {
            }

            public function __call(string $niveau, array $arguments): void
            {
                $this->entrees[] = ['niveau' => $niveau, 'message' => $arguments[0], 'contexte' => $arguments[1] ?? []];
            }
        };

        Log::spy();
        Log::shouldReceive('channel')->with(RattachementService::CANAL_LOG)->andReturn($canal);

        return $entrees;
    }

    private function makeHopital(string $nom, bool $hide = false): Hopital
    {
        return Hopital::create([
            'name' => $nom,
            'adresse' => '1 rue du Test',
            'telephone' => '0100000000',
            'ville' => 'Paris',
            'hide' => $hide,
        ]);
    }
}
