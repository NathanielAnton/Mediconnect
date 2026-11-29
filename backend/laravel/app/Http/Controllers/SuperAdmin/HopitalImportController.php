<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\HopitalImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HopitalImportController extends Controller
{
    public function __construct(private HopitalImportService $import)
    {
    }

    public function regles(): JsonResponse
    {
        return response()->json([
            'colonnes' => HopitalImportService::description(),
            'max_lignes' => HopitalImportService::MAX_LIGNES,
        ]);
    }

    public function analyser(Request $request): JsonResponse
    {
        $donnees = $this->valider($request);

        return response()->json($this->import->analyser($donnees['en_tete'], $donnees['lignes']));
    }

    public function store(Request $request): JsonResponse
    {
        $donnees = $this->valider($request);
        $resultat = $this->import->importer($donnees['en_tete'], $donnees['lignes']);

        if (! $resultat['valide']) {
            return response()->json([
                'message' => "Import refusé : corrigez les erreurs du fichier. Aucun établissement n'a été importé.",
                'rapport' => $resultat['rapport'],
            ], 422);
        }

        return response()->json([
            'message' => "{$resultat['nb_importes']} établissement(s) importé(s). Ils sont masqués jusqu'à leur réaffichage.",
            'nb_importes' => $resultat['nb_importes'],
        ], 201);
    }

    private function valider(Request $request): array
    {
        $maxCellule = HopitalImportService::MAX_CELLULE;

        return $request->validate([
            'en_tete' => ['required', 'array', 'max:'.HopitalImportService::MAX_COLONNES],
            'en_tete.*' => ['nullable', 'string', 'max:'.$maxCellule],
            'lignes' => ['required', 'array', 'max:'.HopitalImportService::MAX_LIGNES],
            'lignes.*.numero' => ['required', 'integer', 'min:2', 'distinct'],
            'lignes.*.cellules' => ['required', 'array', 'max:'.HopitalImportService::MAX_COLONNES],
            'lignes.*.cellules.*' => ['nullable', 'string', 'max:'.$maxCellule],
        ], [
            'en_tete.required' => "Le fichier ne contient pas d'en-tête.",
            'lignes.required' => 'Le fichier ne contient aucune ligne de données.',
            'lignes.max' => 'Le fichier dépasse la limite de '.HopitalImportService::MAX_LIGNES.' lignes.',
        ]);
    }
}
