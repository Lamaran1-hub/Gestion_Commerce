<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\MessageEquipe;
use App\Models\User;
use App\Services\MessagerieService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Messagerie d'équipe (Bloc 6 de docs/PROMPT_FINALISATION.md).
 * L'accès à un fil se revérifie à chaque action (jamais seulement à la création) : {conversation} et
 * {message} ne sont pas cloisonnés par la portée boutique habituelle (un direct peut traverser tout
 * le réseau), donc chaque méthode appelle explicitement accessiblePar().
 */
class MessagerieController extends Controller
{
    public function __construct(private MessagerieService $service)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $canal = $this->service->conversationBoutique($user->boutique_id);
        $directs = \App\Models\ConversationParticipant::where('user_id', $user->id)
            ->whereHas('conversation', fn ($q) => $q->where('type', 'direct'))
            ->with(['conversation.participants.user'])->get()->pluck('conversation')
            ->sortByDesc('updated_at')->values();

        return view('messagerie.index', ['canal' => $canal, 'directs' => $directs, 'user' => $user, 'service' => $this->service]);
    }

    public function nouveauDirect(Request $request)
    {
        return view('messagerie.nouveau', ['collegues' => $this->service->collegues($request->user())]);
    }

    public function storeDirect(Request $request, User $destinataire)
    {
        $c = $this->service->conversationDirecte($request->user(), $destinataire);

        return redirect()->route('messagerie.show', $c);
    }

    public function show(Request $request, Conversation $conversation)
    {
        $user = $request->user();
        abort_unless($conversation->accessiblePar($user), 404);
        $this->service->marquerLu($conversation, $user);

        return view('messagerie.show', ['c' => $conversation, 'messages' => $conversation->messages()->with('auteur')->get(),
            'nom' => $conversation->nomPour($user), 'user' => $user]);
    }

    /** Interrogation régulière (15 s) : nouveaux messages depuis le dernier connu. */
    public function nouveaux(Request $request, Conversation $conversation)
    {
        $user = $request->user();
        abort_unless($conversation->accessiblePar($user), 404);
        $apres = (int) $request->integer('apres');
        $messages = $conversation->messages()->with('auteur')->where('id', '>', $apres)->get();
        if ($messages->isNotEmpty()) {
            $this->service->marquerLu($conversation, $user);
        }

        return response()->json($messages->map(fn (MessageEquipe $m) => $this->versJson($m, $user)));
    }

    public function store(Request $request, Conversation $conversation)
    {
        abort_unless($conversation->accessiblePar($request->user()), 404);
        $request->validate([
            'corps' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.(MessagerieService::TAILLE_MAX_PHOTO / 1024)],
            'audio' => ['nullable', 'file', 'mimes:webm,ogg,mp3,wav,m4a', 'max:'.(MessagerieService::TAILLE_MAX_AUDIO / 1024)],
        ]);
        $m = $this->service->envoyer($conversation, $request->user(), $request->only(['corps', 'photo', 'audio']));

        if ($request->wantsJson()) {
            return response()->json($this->versJson($m, $request->user()));
        }

        return back();
    }

    public function piece(Request $request, MessageEquipe $message)
    {
        abort_unless($message->fichier && $message->conversation->accessiblePar($request->user()), 404);
        abort_unless(Storage::disk('local')->exists($message->fichier), 404);

        return Storage::disk('local')->response($message->fichier);
    }

    public function nonLus(Request $request)
    {
        return response()->json(['total' => $this->service->nonLus($request->user())]);
    }

    private function versJson(MessageEquipe $m, User $pourUtilisateur): array
    {
        return [
            'id' => $m->id, 'corps' => $m->corps, 'type' => $m->type,
            'auteur' => $m->auteur->nomComplet(), 'moi' => $m->user_id === $pourUtilisateur->id,
            'heure' => $m->created_at->format('H:i'),
            'piece' => $m->fichier ? route('messagerie.piece', $m) : null,
        ];
    }
}
