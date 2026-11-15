<?php

namespace Tests\Feature;

use App\Models\Hopital;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\RendezVousFixtures;
use Tests\Feature\Concerns\SessionAuth;
use Tests\TestCase;

class SuperAdminHopitalImportTest extends TestCase
{
    use RefreshDatabase;
    use RendezVousFixtures;

    private const ENTETE = ['Nom', 'Adresse', 'Téléphone', 'Ville', 'Email', 'Description'];

    protected function setUp(): void
    {
        parent::setUp();

        SessionAuth::actingAs($this->makeUserWithRole('super-admin'));
    }

    public function test_regles_listent_les_colonnes_et_le_maximum_de_lignes(): void
    {
        $this->getJson('/api/super-admin/etablissements/import/regles')
            ->assertOk()
            ->assertJsonPath('max_lignes', 1000)
            ->assertJsonCount(6, 'colonnes')
            ->assertJsonPath('colonnes.0.cle', 'name')
            ->assertJsonPath('colonnes.0.obligatoire', true)
            ->assertJsonPath('colonnes.4.cle', 'email')
            ->assertJsonPath('colonnes.4.obligatoire', false);
    }

    public function test_fichier_valide_est_analyse_sans_rien_inserer(): void
    {
        $this->postJson('/api/super-admin/etablissements/import/analyser', $this->fichier([
            $this->ligne(2, ['Clinique Lumière', '10 rue Foch', '+33 6 12 34 56 78', 'Nantes', 'contact@lumiere.fr', 'Généraliste']),
            $this->ligne(3, ['Hôpital Nord', '2 boulevard Nord', '+33 1 23 45 67 89', 'Lille', '', '']),
        ]))
            ->assertOk()
            ->assertJsonPath('valide', true)
            ->assertJsonPath('nb_lignes', 2)
            ->assertJsonPath('nb_valides', 2)
            ->assertJsonPath('nb_erreurs', 0);

        $this->assertDatabaseCount('hopitals', 0);
    }

    public function test_erreurs_sont_rattachees_au_numero_de_ligne_du_fichier(): void
    {
        $this->postJson('/api/super-admin/etablissements/import/analyser', $this->fichier([
            $this->ligne(2, ['Clinique A', '', '+33 1 23 45 67 89', 'Paris', '', '']),
            $this->ligne(3, ['Clinique B', '1 rue B', '06 12 34 56 78', 'Paris', '', '']),
            $this->ligne(4, ['Clinique C', '1 rue C', '+33 1 23 45 67 89', 'Paris', 'pas-un-email', '']),
        ]))
            ->assertOk()
            ->assertJsonPath('valide', false)
            ->assertJsonPath('nb_erreurs', 3)
            ->assertJsonPath('lignes.0.numero', 2)
            ->assertJsonPath('lignes.0.erreurs.0.colonne', 'adresse')
            ->assertJsonPath('lignes.1.numero', 3)
            ->assertJsonPath('lignes.1.erreurs.0.colonne', 'telephone')
            ->assertJsonPath('lignes.2.numero', 4)
            ->assertJsonPath('lignes.2.erreurs.0.colonne', 'email');
    }

    public function test_colonne_obligatoire_absente_bloque_le_fichier(): void
    {
        $this->postJson('/api/super-admin/etablissements/import/analyser', [
            'en_tete' => ['Nom', 'Adresse', 'Ville', 'Email'],
            'lignes' => [$this->ligne(2, ['Clinique G', '1 rue G', 'Paris', 'g@example.fr'])],
        ])
            ->assertOk()
            ->assertJsonPath('valide', false)
            ->assertJsonPath('erreurs_fichier.0', 'Colonne obligatoire absente : Téléphone.')
            ->assertJsonPath('lignes', []);
    }

    public function test_colonne_inconnue_est_signalee_et_ignoree(): void
    {
        $this->postJson('/api/super-admin/etablissements/import/analyser', [
            'en_tete' => ['Nom', 'Adresse', 'Téléphone', 'Ville', 'Site web'],
            'lignes' => [$this->ligne(2, ['Clinique D', '1 rue D', '+33 1 23 45 67 89', 'Paris', 'www.d.fr'])],
        ])
            ->assertOk()
            ->assertJsonPath('valide', true)
            ->assertJsonPath('colonnes_inconnues.0', 'Site web');
    }

    public function test_doublon_existant_en_base_ignore_la_casse_et_les_espaces(): void
    {
        Hopital::create([
            'name' => 'Clinique Existante',
            'adresse' => '1 avenue Test',
            'telephone' => '+33112345678',
            'ville' => 'Lyon',
        ]);

        $this->postJson('/api/super-admin/etablissements/import/analyser', $this->fichier([
            $this->ligne(2, ['  clinique   EXISTANTE ', '1 rue H', '+33 1 23 45 67 89', 'lyon', '', '']),
        ]))
            ->assertOk()
            ->assertJsonPath('valide', false)
            ->assertJsonPath('lignes.0.erreurs.0.colonne', 'name')
            ->assertJsonPath('lignes.0.erreurs.0.message', 'Un établissement de même nom et même ville existe déjà.');
    }

    public function test_doublon_dans_le_fichier_est_refuse_mais_meme_nom_autre_ville_passe(): void
    {
        $this->postJson('/api/super-admin/etablissements/import/analyser', $this->fichier([
            $this->ligne(2, ['Clinique E', '1 rue E', '+33 1 23 45 67 89', 'Paris', '', '']),
            $this->ligne(3, ['clinique e', '2 rue E', '+33 1 23 45 67 89', 'PARIS', '', '']),
            $this->ligne(4, ['Clinique E', '3 rue E', '+33 1 23 45 67 89', 'Lyon', '', '']),
        ]))
            ->assertOk()
            ->assertJsonPath('valide', false)
            ->assertJsonPath('nb_erreurs', 1)
            ->assertJsonPath('lignes.1.erreurs.0.message', 'Même nom et même ville que la ligne 2.')
            ->assertJsonPath('lignes.2.erreurs', []);
    }

    public function test_store_refuse_tout_si_une_ligne_est_en_erreur(): void
    {
        $this->postJson('/api/super-admin/etablissements/import', $this->fichier([
            $this->ligne(2, ['Clinique I', '1 rue I', '+33 1 23 45 67 89', 'Paris', '', '']),
            $this->ligne(3, ['Clinique J', '1 rue J', '0612345678', 'Paris', '', '']),
        ]))
            ->assertStatus(422)
            ->assertJsonPath('rapport.valide', false)
            ->assertJsonPath('rapport.lignes.1.numero', 3);

        $this->assertDatabaseCount('hopitals', 0);
    }

    public function test_store_importe_toutes_les_lignes_masquees(): void
    {
        $this->postJson('/api/super-admin/etablissements/import', $this->fichier([
            $this->ligne(2, ['Clinique K', '1 rue K', '+33 1 23 45 67 89', 'Paris', 'k@example.fr', 'Description K']),
            $this->ligne(3, ['Clinique L', '1 rue L', '+33 6 12 34 56 78', 'Lyon', '', '']),
        ]))
            ->assertCreated()
            ->assertJsonPath('nb_importes', 2);

        $this->assertDatabaseCount('hopitals', 2);
        $this->assertDatabaseHas('hopitals', ['name' => 'Clinique K', 'email' => 'k@example.fr', 'hide' => true]);
        $this->assertDatabaseHas('hopitals', ['name' => 'Clinique L', 'email' => null, 'description' => null, 'hide' => true]);
    }

    public function test_fichier_au_dela_de_la_limite_de_lignes_est_refuse(): void
    {
        $lignes = [];
        for ($numero = 2; $numero <= 1002; $numero++) {
            $lignes[] = $this->ligne($numero, ['Clinique M', '1 rue M', '+33 1 23 45 67 89', 'Paris', '', '']);
        }

        $this->postJson('/api/super-admin/etablissements/import/analyser', $this->fichier($lignes))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['lignes']);
    }

    public function test_directeur_ne_peut_pas_importer(): void
    {
        SessionAuth::actingAs($this->makeUserWithRole('directeur'));

        $this->postJson('/api/super-admin/etablissements/import', $this->fichier([
            $this->ligne(2, ['Clinique N', '1 rue N', '+33 1 23 45 67 89', 'Paris', '', '']),
        ]))->assertForbidden();

        $this->assertDatabaseCount('hopitals', 0);
    }

    private function ligne(int $numero, array $cellules): array
    {
        return ['numero' => $numero, 'cellules' => $cellules];
    }

    private function fichier(array $lignes): array
    {
        return ['en_tete' => self::ENTETE, 'lignes' => $lignes];
    }
}
