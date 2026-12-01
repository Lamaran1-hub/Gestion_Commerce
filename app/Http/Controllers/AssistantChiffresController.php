<?php

namespace App\Http\Controllers;

use App\Services\AssistantChiffres;
use App\Services\AssistantIa;
use Illuminate\Http\Request;

/** Assistant chiffres (Bloc 7 de docs/PROMPT_FINALISATION.md). */
class AssistantChiffresController extends Controller
{
    public function __construct(private AssistantChiffres $service)
    {
    }

    public function index(Request $request)
    {
        return view('assistant-chiffres.index', ['questions' => AssistantChiffres::QUESTIONS, 'iaActive' => AssistantIa::active()]);
    }

    public function repondre(Request $request, string $question)
    {
        abort_unless(array_key_exists($question, AssistantChiffres::QUESTIONS), 404);
        $reponse = $this->service->repondre($question, $request->user()->aPermission('produits.prix_achat'));

        return view('assistant-chiffres.reponse', ['r' => $reponse, 'question' => $question, 'questions' => AssistantChiffres::QUESTIONS]);
    }

    /** Étape 2, optionnelle : question libre, répondue uniquement via les fonctions ci-dessus (jamais de SQL généré). */
    public function poserLibre(Request $request, AssistantIa $ia)
    {
        abort_unless(AssistantIa::active(), 404);
        $d = $request->validate(['question' => ['required', 'string', 'max:300']]);
        $reponse = $ia->repondre($d['question'], $request->user()->aPermission('produits.prix_achat'));

        return view('assistant-chiffres.reponse-libre', ['question' => $d['question'], 'reponse' => $reponse]);
    }
}
