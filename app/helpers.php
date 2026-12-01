<?php

use App\Support\BoutiqueCourante;
use App\Support\NombreEnLettres;

if (! function_exists('gnf')) {
    /** Formate un montant en francs guinéens : 1 250 000 GNF */
    function gnf(int|float|string|null $montant, bool $symbole = true): string
    {
        $texte = number_format((int) round((float) $montant), 0, ',', ' ');

        return $symbole ? $texte.' GNF' : $texte;
    }
}

if (! function_exists('devise')) {
    /** Montant en devise étrangère : « 100 $ », « 50,50 € », « 10 000 FCFA ». */
    function devise(int|float|string|null $montant, string $code): string
    {
        $m = (float) $montant;
        $symbole = config('gestion.devises.'.$code.'.1', $code);

        return number_format($m, fmod($m, 1) == 0.0 ? 0 : 2, ',', ' ').' '.$symbole;
    }
}

if (! function_exists('qte')) {
    /** Affiche une quantité sans décimales inutiles : 12 ou 2,5 */
    function qte(int|float|string|null $valeur): string
    {
        $v = (float) $valeur;

        return fmod($v, 1.0) == 0.0 ? number_format($v, 0, ',', ' ') : rtrim(rtrim(number_format($v, 2, ',', ' '), '0'), ',');
    }
}

if (! function_exists('montant_saisi')) {
    /** Convertit une saisie « 1 250 000 » ou « 1.250.000 » en entier. */
    function montant_saisi(mixed $valeur): int
    {
        return (int) preg_replace('/[^\d]/', '', (string) $valeur);
    }
}

if (! function_exists('montant_en_lettres')) {
    function montant_en_lettres(int $montant): string
    {
        return NombreEnLettres::convertir($montant).' franc'.($montant > 1 ? 's' : '').' guinéen'.($montant > 1 ? 's' : '');
    }
}

if (! function_exists('boutique')) {
    function boutique(): ?\App\Models\Boutique
    {
        return app(BoutiqueCourante::class)->get();
    }
}

if (! function_exists('boutique_affichee')) {
    /**
     * Boutique dont on affiche l'identité : celle de l'utilisateur connecté,
     * sinon la dernière boutique connectée sur cet appareil (page de connexion).
     */
    function boutique_affichee(): ?\App\Models\Boutique
    {
        if (auth()->check()) {
            return boutique() ?? auth()->user()->boutique;
        }
        $slug = request()->cookie('gn_boutique');
        if (is_string($slug) && $slug !== '' && ($b = \App\Models\Boutique::where('slug', $slug)->first())) {
            return $b;
        }

        // Installation avec une seule boutique : c'est forcément la sienne
        return \App\Models\Boutique::count() === 1 ? \App\Models\Boutique::first() : null;
    }
}

if (! function_exists('logo_plateforme')) {
    /** Logo du logiciel : celui téléversé par le propriétaire, sinon le logo générique. */
    function logo_plateforme(): string
    {
        $logo = \App\Support\Plateforme::get('logo');

        return $logo && \Illuminate\Support\Facades\Storage::disk('public')->exists($logo)
            ? asset('storage/'.$logo) : asset(config('gestion.logo'));
    }
}

if (! function_exists('choix_autre')) {
    /**
     * Valeur d'un <select data-autre> : si « Autre » est choisi et qu'une précision
     * a été saisie (champ {nom}_autre), c'est la précision qui est retenue.
     */
    function choix_autre(string $champ, string $valeurAutre = 'Autre'): ?string
    {
        $valeur = request($champ);
        $precision = trim((string) request($champ.'_autre'));

        return $valeur === $valeurAutre && $precision !== '' ? $precision : $valeur;
    }
}

if (! function_exists('reference_paiement')) {
    /** Référence d'un paiement ; pour le mode « Autre », la précision saisie la précède. */
    function reference_paiement(): ?string
    {
        $reference = trim((string) request('reference'));
        $precision = request('mode') === 'autre' ? trim((string) request('mode_autre')) : '';
        $texte = collect([$precision, $reference])->filter()->implode(' — ');

        return $texte !== '' ? mb_substr($texte, 0, 190) : null;
    }
}

if (! function_exists('accord_responsable')) {
    /** Responsable qui a tapé son code sur la caisse pour accorder la remise (null si aucun code saisi). */
    function accord_responsable(\Illuminate\Http\Request $request): ?\App\Models\User
    {
        $code = trim((string) $request->input('code_accord'));
        if ($code === '') {
            return null;
        }

        return app(\App\Services\AccordResponsable::class)->verifier((int) $request->input('responsable_id'), mb_substr($code, 0, 10), $request->user());
    }
}

if (! function_exists('caissierActif')) {
    /**
     * Vendeur à qui la vente en cours est attribuée sur une caisse partagée (« Changer de vendeur »), sinon
     * l'utilisateur réellement connecté. Sert uniquement à attribuer Vente.user_id (commissions, objectifs) :
     * le tiroir (fond, clôture, paiements) et tous les droits restent ceux de l'utilisateur Laravel connecté
     * (auth()->user()), jamais ceux du caissier actif.
     */
    function caissierActif(): ?\App\Models\User
    {
        $id = session('caissier_id');
        if (! $id) {
            return auth()->user();
        }
        $vendeur = \App\Models\User::find($id);
        if (! $vendeur || ! $vendeur->actif || $vendeur->boutique_id !== auth()->user()?->boutique_id) {
            session()->forget('caissier_id');   // collègue désactivé ou changé de boutique entre-temps

            return auth()->user();
        }

        return $vendeur;
    }
}

if (! function_exists('fonction')) {
    /** La fonction est-elle disponible dans la formule de la boutique courante ? */
    function fonction(string $cle): bool
    {
        return (bool) boutique()?->aFonction($cle);
    }
}

if (! function_exists('metier')) {
    /** L'écran de ce métier est-il actif pour la boutique courante (secteur + formule) ? */
    function metier(string $cle): bool
    {
        return (bool) boutique()?->metierActif($cle);
    }
}

if (! function_exists('libelle_mode')) {
    function libelle_mode(?string $mode): string
    {
        return config('gestion.modes_paiement')[$mode] ?? match ($mode) { 'fidelite' => 'Points de fidélité', 'avoir' => 'Avoir client', 'acompte' => 'Acompte déjà versé', 'carte_cadeau' => 'Carte cadeau', 'echange' => 'Bon d\'échange', 'avoir_fournisseur' => 'Avoir fournisseur', default => (string) $mode };
    }
}

if (! function_exists('lien_whatsapp')) {
    /**
     * Lien WhatsApp avec message prérempli. Les numéros guinéens à 9 chiffres (6XX…)
     * reçoivent l'indicatif 224. Renvoie null sans numéro exploitable.
     */
    function lien_whatsapp(?string $telephone, string $message = ''): ?string
    {
        $chiffres = preg_replace('/\D/', '', (string) $telephone);
        if (strlen($chiffres) === 9 && str_starts_with($chiffres, '6')) {
            $chiffres = '224'.$chiffres;
        }
        if (strlen($chiffres) < 8) {
            return null;
        }

        return 'https://wa.me/'.$chiffres.($message !== '' ? '?text='.rawurlencode($message) : '');
    }
}

if (! function_exists('lien_sms')) {
    /**
     * Lien SMS avec message prérempli (même normalisation de numéro que lien_whatsapp). Le message
     * se pré-remplit sur Android ; sur iPhone, le SMS s'ouvre mais le texte reste à coller soi-même.
     */
    function lien_sms(?string $telephone, string $message = ''): ?string
    {
        $chiffres = preg_replace('/\D/', '', (string) $telephone);
        if (strlen($chiffres) === 9 && str_starts_with($chiffres, '6')) {
            $chiffres = '224'.$chiffres;
        }
        if (strlen($chiffres) < 8) {
            return null;
        }

        return 'sms:+'.$chiffres.($message !== '' ? '?body='.rawurlencode($message) : '');
    }
}

if (! function_exists('numero_guinee')) {
    /**
     * Normalise un numéro mobile guinéen au format international sans « + » (224 6XX XX XX XX).
     * Renvoie null si le numéro n'est pas un mobile guinéen valide.
     */
    function numero_guinee(?string $saisie): ?string
    {
        $chiffres = preg_replace('/\D/', '', (string) $saisie);
        if (str_starts_with($chiffres, '00224')) {
            $chiffres = substr($chiffres, 5);
        } elseif (str_starts_with($chiffres, '224') && strlen($chiffres) === 12) {
            $chiffres = substr($chiffres, 3);
        }

        return preg_match('/^6\d{8}$/', $chiffres) ? '224'.$chiffres : null;
    }
}

if (! function_exists('numero_local')) {
    /** Partie locale d'un numéro guinéen, pour un champ précédé de « +224 » : 622 00 00 00 */
    function numero_local(?string $numero): string
    {
        $n = numero_guinee($numero);

        return $n ? substr($n, 3, 3).' '.implode(' ', str_split(substr($n, 6), 2)) : (string) $numero;
    }
}

if (! function_exists('numero_affiche')) {
    /** Affiche un numéro guinéen lisiblement : +224 627 40 68 34 */
    function numero_affiche(?string $numero): string
    {
        $n = numero_guinee($numero);

        return $n ? '+224 '.substr($n, 3, 3).' '.implode(' ', str_split(substr($n, 6), 2)) : (string) $numero;
    }
}
