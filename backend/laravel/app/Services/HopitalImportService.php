<?php

namespace App\Services;

use App\Models\Hopital;
use App\Rules\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class HopitalImportService
{
    public const MAX_LIGNES = 1000;

    public const MAX_COLONNES = 50;

    public const MAX_CELLULE = 1000;

    // Messages génériques par règle : l'attribut est le libellé de la colonne.
    private const MESSAGES = [
        'required' => 'Le champ :attribute est obligatoire.',
        'max' => 'Le champ :attribute ne peut pas dépasser :max caractères.',
        'email' => "Le champ :attribute n'est pas une adresse email valide.",
    ];

    /**
     * @return array<string, array{libelle: string, obligatoire: bool, type: string, max: int, entetes: string[], exemple: string}>
     */
    public static function colonnes(): array
    {
        return [
            'name' => [
                'libelle' => 'Nom',
                'obligatoire' => true,
                'type' => 'Texte',
                'max' => 255,
                'entetes' => ['Nom', "Nom de l'établissement"],
                'exemple' => 'Clinique Saint-Joseph',
            ],
            'adresse' => [
                'libelle' => 'Adresse',
                'obligatoire' => true,
                'type' => 'Texte',
                'max' => 255,
                'entetes' => ['Adresse'],
                'exemple' => '12 rue de la Santé',
            ],
            'telephone' => [
                'libelle' => 'Téléphone',
                'obligatoire' => true,
                'type' => 'Téléphone international',
                'max' => 20,
                'entetes' => ['Téléphone', 'Telephone'],
                'exemple' => '+33 1 23 45 67 89',
            ],
            'ville' => [
                'libelle' => 'Ville',
                'obligatoire' => true,
                'type' => 'Texte',
                'max' => 255,
                'entetes' => ['Ville'],
                'exemple' => 'Paris',
            ],
            'email' => [
                'libelle' => 'Email',
                'obligatoire' => false,
                'type' => 'Email',
                'max' => 255,
                'entetes' => ['Email', 'E-mail'],
                'exemple' => 'contact@clinique-exemple.fr',
            ],
            'description' => [
                'libelle' => 'Description',
                'obligatoire' => false,
                'type' => 'Texte',
                'max' => 1000,
                'entetes' => ['Description'],
                'exemple' => 'Clinique généraliste',
            ],
        ];
    }

    public static function description(): array
    {
        return collect(self::colonnes())
            ->map(fn (array $colonne, string $cle) => ['cle' => $cle] + $colonne)
            ->values()
            ->all();
    }

    public static function cleDoublon(string $nom, string $ville): string
    {
        return self::normaliserTexte($nom).'|'.self::normaliserTexte($ville);
    }

    /**
     * Analyse le fichier sans rien écrire. Les lignes n'ont de sens que si l'en-tête est valide.
     */
    public function analyser(array $enTete, array $lignes): array
    {
        $colonnes = self::colonnes();
        $erreursFichier = [];
        $colonnesInconnues = [];
        $positions = [];

        foreach ($enTete as $position => $entete) {
            $libelle = trim((string) $entete);

            if ($libelle === '') {
                continue;
            }

            $cle = $this->cleDeColonne($libelle);

            if ($cle === null) {
                $colonnesInconnues[] = $libelle;
            } elseif (isset($positions[$cle])) {
                $erreursFichier[] = "Le champ {$colonnes[$cle]['libelle']} apparaît plusieurs fois dans l'en-tête.";
            } else {
                $positions[$cle] = $position;
            }
        }

        foreach ($colonnes as $cle => $colonne) {
            if ($colonne['obligatoire'] && ! isset($positions[$cle])) {
                $erreursFichier[] = "Colonne obligatoire absente : {$colonne['libelle']}.";
            }
        }

        $lignesDonnees = array_values(array_filter($lignes, fn (array $ligne) => $this->ligneNonVide($ligne)));

        if ($lignesDonnees === []) {
            $erreursFichier[] = 'Le fichier ne contient aucune ligne de données.';
        }

        if ($erreursFichier !== []) {
            return $this->rapport(count($lignesDonnees), $erreursFichier, $colonnesInconnues, []);
        }

        $etablissementsExistants = $this->clesEtablissementsExistants();
        $clesDuFichier = [];
        $lignesAnalysees = [];

        foreach ($lignesDonnees as $ligne) {
            $donnees = [];

            foreach (array_keys($colonnes) as $cle) {
                $donnees[$cle] = isset($positions[$cle])
                    ? $this->nettoyerCellule($ligne['cellules'][$positions[$cle]] ?? null)
                    : null;
            }

            $erreurs = $this->validerLigne($donnees);

            if (! isset($erreurs['name']) && ! isset($erreurs['ville'])) {
                $cleDoublon = self::cleDoublon($donnees['name'], $donnees['ville']);

                if (isset($etablissementsExistants[$cleDoublon])) {
                    $erreurs['name'] = 'Un établissement de même nom et même ville existe déjà.';
                } elseif (isset($clesDuFichier[$cleDoublon])) {
                    $erreurs['name'] = "Même nom et même ville que la ligne {$clesDuFichier[$cleDoublon]}.";
                } else {
                    $clesDuFichier[$cleDoublon] = $ligne['numero'];
                }
            }

            $listeErreurs = [];

            foreach ($erreurs as $colonne => $message) {
                $listeErreurs[] = ['colonne' => $colonne, 'message' => $message];
            }

            $lignesAnalysees[] = [
                'numero' => $ligne['numero'],
                'donnees' => $donnees,
                'erreurs' => $listeErreurs,
            ];
        }

        return $this->rapport(count($lignesDonnees), [], $colonnesInconnues, $lignesAnalysees);
    }

    /**
     * Revérifie puis insère toutes les lignes dans une seule transaction (tout ou rien).
     */
    public function importer(array $enTete, array $lignes): array
    {
        return DB::transaction(function () use ($enTete, $lignes) {
            $rapport = $this->analyser($enTete, $lignes);

            if (! $rapport['valide']) {
                return ['valide' => false, 'rapport' => $rapport];
            }

            foreach ($rapport['lignes'] as $ligne) {
                Hopital::create($ligne['donnees'] + ['hide' => true]);
            }

            return ['valide' => true, 'nb_importes' => count($rapport['lignes'])];
        });
    }

    private function rapport(int $nbLignes, array $erreursFichier, array $colonnesInconnues, array $lignes): array
    {
        $nbErreurs = count(array_filter($lignes, fn (array $ligne) => $ligne['erreurs'] !== []));

        return [
            'valide' => $erreursFichier === [] && $nbErreurs === 0 && $lignes !== [],
            'nb_lignes' => $nbLignes,
            'nb_valides' => count($lignes) - $nbErreurs,
            'nb_erreurs' => $nbErreurs,
            'erreurs_fichier' => $erreursFichier,
            'colonnes_inconnues' => $colonnesInconnues,
            'lignes' => $lignes,
        ];
    }

    private function cleDeColonne(string $entete): ?string
    {
        $normalise = self::normaliserEntete($entete);

        foreach (self::colonnes() as $cle => $colonne) {
            foreach ($colonne['entetes'] as $alias) {
                if (self::normaliserEntete($alias) === $normalise) {
                    return $cle;
                }
            }
        }

        return null;
    }

    private static function normaliserEntete(string $valeur): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($valeur)));
    }

    private static function normaliserTexte(string $texte): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($texte)));
    }

    private function ligneNonVide(array $ligne): bool
    {
        return array_filter($ligne['cellules'], fn ($cellule) => trim((string) $cellule) !== '') !== [];
    }

    private function nettoyerCellule(mixed $valeur): ?string
    {
        $texte = trim((string) $valeur);

        return $texte === '' ? null : $texte;
    }

    private function validerLigne(array $donnees): array
    {
        $validateur = Validator::make(
            $donnees,
            self::regles(),
            self::MESSAGES,
            array_map(fn (array $colonne) => $colonne['libelle'], self::colonnes())
        );

        $erreurs = [];

        foreach ($validateur->errors()->messages() as $colonne => $messages) {
            $erreurs[$colonne] = $messages[0];
        }

        return $erreurs;
    }

    private static function regles(): array
    {
        $regles = [];

        foreach (self::colonnes() as $cle => $colonne) {
            $base = ['bail', $colonne['obligatoire'] ? 'required' : 'nullable', 'max:'.$colonne['max']];

            $regles[$cle] = match ($cle) {
                'email' => [...$base, 'email'],
                'telephone' => [...$base, new PhoneNumber()],
                default => $base,
            };
        }

        return $regles;
    }

    private function clesEtablissementsExistants(): array
    {
        return Hopital::query()
            ->get(['name', 'ville'])
            ->mapWithKeys(fn (Hopital $hopital) => [self::cleDoublon($hopital->name, $hopital->ville) => true])
            ->all();
    }
}
