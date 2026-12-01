<?php

namespace App\Services;

use App\Exceptions\OperationRefusee;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\MessageEquipe;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Messagerie d'équipe (Bloc 6 de docs/PROMPT_FINALISATION.md).
 *
 * Un fil par boutique (canal partagé) et des messages directs entre membres de l'entreprise (même
 * réseau de boutiques). Photos compressées côté serveur ; notes vocales enregistrées dans le
 * navigateur stockées telles quelles. Toutes les pièces jointes sur le disque privé, jamais servies
 * par une URL directe.
 */
class MessagerieService
{
    public const TAILLE_MAX_PHOTO = 5 * 1024 * 1024;

    public const TAILLE_MAX_AUDIO = 8 * 1024 * 1024;

    private const COTE_MAX_PHOTO = 1600;

    /** Membres de l'entreprise (même réseau de boutiques) avec qui échanger des messages directs. */
    public function collegues(User $utilisateur): \Illuminate\Support\Collection
    {
        $ids = $utilisateur->boutique?->reseau()->pluck('id') ?? collect([$utilisateur->boutique_id]);

        return User::whereIn('boutique_id', $ids)->where('actif', true)->where('id', '!=', $utilisateur->id)
            ->orderBy('prenom')->get();
    }

    public function conversationBoutique(int $boutiqueId): Conversation
    {
        return Conversation::firstOrCreate(['type' => 'boutique', 'boutique_id' => $boutiqueId]);
    }

    public function conversationDirecte(User $a, User $b): Conversation
    {
        if ($a->id === $b->id) {
            throw new OperationRefusee('Choisissez un collègue différent de vous-même.');
        }
        $reseau = $a->boutique?->reseau()->pluck('id') ?? collect();
        if (! $reseau->contains($b->boutique_id)) {
            throw new OperationRefusee('Ce collègue n\'appartient pas à votre entreprise.');
        }
        $cle = implode('-', [min($a->id, $b->id), max($a->id, $b->id)]);

        return DB::transaction(function () use ($cle, $a, $b) {
            $c = Conversation::firstOrCreate(['type' => 'direct', 'cle_paire' => $cle]);
            foreach ([$a->id, $b->id] as $userId) {
                ConversationParticipant::firstOrCreate(['conversation_id' => $c->id, 'user_id' => $userId]);
            }

            return $c;
        });
    }

    /** @param  array{corps?:string|null, photo?:UploadedFile|null, audio?:UploadedFile|null}  $d */
    public function envoyer(Conversation $c, User $auteur, array $d): MessageEquipe
    {
        if (! $c->accessiblePar($auteur)) {
            throw new OperationRefusee('Vous ne faites pas partie de cette conversation.');
        }
        $type = 'texte';
        $fichier = null;
        if (! empty($d['photo'])) {
            $type = 'photo';
            $fichier = $this->stockerPhotoCompressee($d['photo'], $c->id);
        } elseif (! empty($d['audio'])) {
            $type = 'audio';
            $fichier = $d['audio']->store('messagerie/'.$c->id, 'local');
        }
        $corps = trim((string) ($d['corps'] ?? ''));
        if ($corps === '' && ! $fichier) {
            throw new OperationRefusee('Le message est vide.');
        }

        return DB::transaction(function () use ($c, $auteur, $corps, $type, $fichier) {
            $m = MessageEquipe::create(['conversation_id' => $c->id, 'user_id' => $auteur->id,
                'corps' => $corps ?: null, 'type' => $type, 'fichier' => $fichier, 'created_at' => now()]);
            $c->touch();
            ConversationParticipant::updateOrCreate(['conversation_id' => $c->id, 'user_id' => $auteur->id], ['lu_jusqua_le' => now()]);

            return $m;
        });
    }

    public function marquerLu(Conversation $c, User $u): void
    {
        ConversationParticipant::updateOrCreate(['conversation_id' => $c->id, 'user_id' => $u->id], ['lu_jusqua_le' => now()]);
    }

    public function nonLusPour(Conversation $c, User $u): int
    {
        $luJusqua = ConversationParticipant::where('conversation_id', $c->id)->where('user_id', $u->id)->value('lu_jusqua_le');

        return MessageEquipe::where('conversation_id', $c->id)->where('user_id', '!=', $u->id)
            ->when($luJusqua, fn ($q) => $q->where('created_at', '>', $luJusqua))->count();
    }

    /** Nombre total de messages non lus, tous fils confondus (canal de la boutique + messages directs). */
    public function nonLus(User $u): int
    {
        $total = $this->nonLusPour($this->conversationBoutique($u->boutique_id), $u);
        $directs = ConversationParticipant::where('user_id', $u->id)->whereHas('conversation', fn ($q) => $q->where('type', 'direct'))
            ->with('conversation')->get();
        foreach ($directs as $p) {
            $total += $this->nonLusPour($p->conversation, $u);
        }

        return $total;
    }

    private function stockerPhotoCompressee(UploadedFile $photo, int $conversationId): string
    {
        [$largeur, $hauteur] = getimagesize($photo->getRealPath());
        $ratio = min(1, self::COTE_MAX_PHOTO / max($largeur, $hauteur));
        $nvLargeur = (int) round($largeur * $ratio);
        $nvHauteur = (int) round($hauteur * $ratio);

        $source = match ($photo->getMimeType()) {
            'image/png' => imagecreatefrompng($photo->getRealPath()),
            'image/webp' => imagecreatefromwebp($photo->getRealPath()),
            default => imagecreatefromjpeg($photo->getRealPath()),
        };
        $cible = imagecreatetruecolor($nvLargeur, $nvHauteur);
        imagecopyresampled($cible, $source, 0, 0, 0, 0, $nvLargeur, $nvHauteur, $largeur, $hauteur);

        ob_start();
        imagejpeg($cible, null, 75);
        $donnees = ob_get_clean();
        imagedestroy($source);
        imagedestroy($cible);

        $chemin = 'messagerie/'.$conversationId.'/'.uniqid('photo_', true).'.jpg';
        Storage::disk('local')->put($chemin, $donnees);

        return $chemin;
    }
}
