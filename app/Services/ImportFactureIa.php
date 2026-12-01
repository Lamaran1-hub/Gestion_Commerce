<?php

namespace App\Services;

use Anthropic\Client;
use App\Models\Fournisseur;
use App\Models\Produit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Import de produits depuis une facture fournisseur, étape IA (Bloc 8 de docs/PROMPT_FINALISATION.md).
 * Claude lit la photo/PDF et propose des lignes (désignation, quantité, prix) rapprochées du catalogue ;
 * rien n'est jamais écrit ici — l'appel se contente de préremplir le formulaire de réception existant
 * (ApprovisionnementController::create), que l'utilisateur vérifie et valide comme une saisie normale.
 */
class ImportFactureIa
{
    private const MODELE = 'claude-opus-5-5';

    /** Score minimal (similar_text, sur 100) pour rapprocher une désignation lue d'un produit existant. */
    private const SEUIL_CORRESPONDANCE = 60;

    public static function active(): bool
    {
        return AssistantIa::active();
    }

    /** @return array{fournisseur_id: ?int, fournisseur_nom: ?string, date_facture: ?string, lignes: array<int, array<string, mixed>>, non_reconnues: array<int, array<string, mixed>>} */
    public function analyser(UploadedFile $fichier): array
    {
        $client = new Client(apiKey: config('services.anthropic.key'));
        $mime = $fichier->getMimeType();
        $donnees = base64_encode((string) file_get_contents($fichier->getRealPath()));
        $document = $mime === 'application/pdf'
            ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $donnees]]
            : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $donnees]];

        $message = $client->messages->create(
            model: self::MODELE,
            maxTokens: 4096,
            system: "Tu lis des factures ou bons de livraison de fournisseurs pour une boutique de commerce en Guinée. ".
                "Extrais chaque ligne de marchandise reçue : désignation telle qu'écrite sur le document, quantité, ".
                "prix unitaire d'achat en francs guinéens (GNF, nombre entier, sans séparateur de milliers). Ignore ".
                'les lignes qui ne sont pas des produits (sous-total, TVA, remise, frais de transport à part). '.
                "Si un champ est illisible ou absent, mets null plutôt que de deviner.",
            messages: [['role' => 'user', 'content' => [$document, ['type' => 'text', 'text' => 'Extrait les lignes de cette facture.']]]],
            outputConfig: ['format' => [
                'type' => 'json_schema',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'fournisseur' => ['type' => ['string', 'null']],
                        'date_facture' => ['type' => ['string', 'null'], 'description' => "Format AAAA-MM-JJ si présent sur le document"],
                        'lignes' => ['type' => 'array', 'items' => [
                            'type' => 'object',
                            'properties' => [
                                'designation' => ['type' => 'string'],
                                'quantite' => ['type' => ['number', 'null']],
                                'prix_unitaire' => ['type' => ['number', 'null']],
                            ],
                            'required' => ['designation', 'quantite', 'prix_unitaire'],
                            'additionalProperties' => false,
                        ]],
                    ],
                    'required' => ['fournisseur', 'date_facture', 'lignes'],
                    'additionalProperties' => false,
                ],
            ]],
        );

        $texte = '';
        foreach ($message->content as $bloc) {
            if ($bloc->type === 'text') {
                $texte .= $bloc->text;
            }
        }
        $data = json_decode($texte, true);

        return $this->correspondre(is_array($data) ? $data : []);
    }

    /**
     * Rapproche les lignes extraites du document (désignation libre) du catalogue de la boutique courante.
     * Isolée de l'appel réseau pour rester testable sans appeler l'API Anthropic.
     *
     * @param  array{fournisseur?: ?string, date_facture?: ?string, lignes?: array<int, array<string, mixed>>}  $data
     */
    public function correspondre(array $data): array
    {
        $produits = Produit::stockables()->where('actif', true)->get(['id', 'designation', 'code_barre', 'prix_achat']);
        $lignes = [];
        $nonReconnues = [];
        foreach ($data['lignes'] ?? [] as $l) {
            $designation = trim((string) ($l['designation'] ?? ''));
            if ($designation === '') {
                continue;
            }
            $quantite = $l['quantite'] ?? null;
            $prix = $l['prix_unitaire'] ?? null;
            $produit = $this->meilleurProduit($designation, $produits);
            if ($produit) {
                $lignes[] = [
                    'produit_id' => $produit->id,
                    'quantite' => $quantite !== null ? max(0.01, round((float) $quantite, 2)) : 1,
                    'prix_achat_unitaire' => $prix !== null ? (int) round((float) $prix) : (int) $produit->prix_achat,
                ];
            } else {
                $nonReconnues[] = ['designation' => $designation, 'quantite' => $quantite !== null ? (float) $quantite : null,
                    'prix_unitaire' => $prix !== null ? (int) round((float) $prix) : null];
            }
        }
        $fournisseurNom = ! empty($data['fournisseur']) ? trim((string) $data['fournisseur']) : null;
        $fournisseurId = $fournisseurNom
            ? Fournisseur::whereRaw('LOWER(nom) = ?', [Str::lower($fournisseurNom)])->value('id') : null;

        return ['fournisseur_id' => $fournisseurId, 'fournisseur_nom' => $fournisseurNom,
            'date_facture' => $data['date_facture'] ?? null, 'lignes' => $lignes, 'non_reconnues' => $nonReconnues];
    }

    private function meilleurProduit(string $designation, Collection $produits): ?Produit
    {
        $cible = Str::of($designation)->ascii()->lower()->toString();
        if ($exact = $produits->first(fn (Produit $p) => Str::of($p->designation)->ascii()->lower()->toString() === $cible)) {
            return $exact;
        }
        if ($parCode = $produits->first(fn (Produit $p) => $p->code_barre && trim($p->code_barre) === trim($designation))) {
            return $parCode;
        }
        $meilleur = null;
        $meilleurScore = 0;
        foreach ($produits as $p) {
            similar_text($cible, Str::of($p->designation)->ascii()->lower()->toString(), $score);
            if ($score > $meilleurScore) {
                $meilleurScore = $score;
                $meilleur = $p;
            }
        }

        return $meilleurScore >= self::SEUIL_CORRESPONDANCE ? $meilleur : null;
    }
}
