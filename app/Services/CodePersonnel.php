<?php

namespace App\Services;

use App\Exceptions\OperationRefusee;
use App\Models\JournalActivite;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Code personnel à la caisse : chaque vendeur actif choisit un code (4 à 6 chiffres, haché comme un mot de
 * passe) pour s'identifier sur une caisse partagée sans taper son mot de passe (« Changer de vendeur »).
 * Distinct du code d'accord du responsable (App\Services\AccordResponsable), qui garde son usage propre.
 *
 * - Unique par boutique : deux collègues ne peuvent pas choisir le même code.
 * - 5 codes faux de suite bloquent la saisie 5 minutes pour ce vendeur.
 */
class CodePersonnel
{
    public const ESSAIS = 5;

    public const BLOCAGE_SECONDES = 300;

    /** Vendeurs actifs de la boutique qui ont choisi un code (pour le sélecteur « Changer de vendeur »). */
    public function collegues(): Collection
    {
        $boutique = boutique();
        if (! $boutique) {
            return collect();
        }

        return User::where('boutique_id', $boutique->id)->where('actif', true)->whereNotNull('code_personnel')
            ->orderBy('prenom')->get()->filter(fn (User $u) => $u->aPermission('ventes.creer'))->values();
    }

    /** Le vendeur choisi, si son code est juste ; sinon un refus (code faux, trop d'essais). */
    public function verifier(int $userId, string $code): User
    {
        $cle = 'code-personnel:'.$userId;
        if (RateLimiter::tooManyAttempts($cle, self::ESSAIS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($cle) / 60);
            throw new OperationRefusee("Trop de codes faux : réessayez dans {$minutes} min.");
        }
        $vendeur = $this->collegues()->firstWhere('id', $userId);
        if (! $vendeur) {
            throw new OperationRefusee('Choisissez le vendeur.');
        }
        $code = trim($code);
        if ($code === '' || ! Hash::check($code, $vendeur->code_personnel)) {
            RateLimiter::hit($cle, self::BLOCAGE_SECONDES);
            JournalActivite::noter('securite', "Code personnel faux saisi pour {$vendeur->nomComplet()} à la caisse");
            $reste = self::ESSAIS - RateLimiter::attempts($cle);
            throw new OperationRefusee('Code incorrect.'.($reste > 0 ? " Encore {$reste} essai(s)." : ' Saisie bloquée 5 min.'));
        }
        RateLimiter::clear($cle);

        return $vendeur;
    }

    /** Choisit, change ou retire (null) le code personnel d'un utilisateur. */
    public function definir(User $user, ?string $code): void
    {
        if ($code !== null) {
            if (! preg_match('/^\d{4,6}$/', $code)) {
                throw new OperationRefusee('Le code doit faire de 4 à 6 chiffres.');
            }
            if (preg_match('/^(\d)\1+$/', $code) || str_contains('0123456789', $code) || str_contains('9876543210', $code)) {
                throw new OperationRefusee('Code trop facile à deviner (1111, 1234…) : choisissez-en un autre.');
            }
            // Unique par boutique : les codes sont hachés, donc comparés un par un en clair
            $collisions = User::where('boutique_id', $user->boutique_id)->whereNotNull('code_personnel')->whereKeyNot($user->id)->get();
            if ($collisions->first(fn (User $c) => Hash::check($code, $c->code_personnel))) {
                throw new OperationRefusee('Ce code est déjà utilisé par un collègue : choisissez-en un autre.');
            }
        }
        $user->forceFill(['code_personnel' => $code === null ? null : Hash::make($code)])->save();
    }
}
