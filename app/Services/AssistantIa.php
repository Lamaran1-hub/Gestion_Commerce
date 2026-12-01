<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Messages\ToolUseBlock;

/**
 * Assistant chiffres, étape 2 (optionnelle, Bloc 7 de docs/PROMPT_FINALISATION.md) : question libre
 * répondue par Claude, mais exclusivement via des appels aux 5 fonctions d'AssistantChiffres — jamais
 * de SQL généré, jamais de donnée inventée. Désactivée par défaut : il faut renseigner ANTHROPIC_API_KEY.
 */
class AssistantIa
{
    private const MODELE = 'claude-opus-5-5';

    private const MAX_TOURS = 4;

    public function __construct(private AssistantChiffres $chiffres)
    {
    }

    public static function active(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    /** @return array{reponse: string, questions_posees: array<int, string>} */
    public function repondre(string $question, bool $peutVoirBenefice): array
    {
        $client = new Client(apiKey: config('services.anthropic.key'));
        $tools = $this->outils();
        $messages = [['role' => 'user', 'content' => $question]];
        $questionsPosees = [];

        $reponse = $client->messages->create(
            model: self::MODELE,
            maxTokens: 1024,
            system: $this->systeme(),
            tools: $tools,
            messages: $messages,
        );

        $tours = 0;
        while ($reponse->stopReason === 'tool_use' && $tours < self::MAX_TOURS) {
            $tours++;
            $resultats = [];
            foreach ($reponse->content as $bloc) {
                if ($bloc instanceof ToolUseBlock) {
                    $questionsPosees[] = $bloc->name;
                    $resultat = array_key_exists($bloc->name, AssistantChiffres::QUESTIONS)
                        ? $this->chiffres->repondre($bloc->name, $peutVoirBenefice)
                        : ['erreur' => 'Question inconnue.'];
                    $resultats[] = [
                        'type' => 'tool_result',
                        'toolUseID' => $bloc->id,
                        'content' => json_encode($resultat, JSON_UNESCAPED_UNICODE),
                    ];
                }
            }

            $messages[] = ['role' => 'assistant', 'content' => $reponse->content];
            $messages[] = ['role' => 'user', 'content' => $resultats];

            $reponse = $client->messages->create(
                model: self::MODELE,
                maxTokens: 1024,
                system: $this->systeme(),
                tools: $tools,
                messages: $messages,
            );
        }

        $texte = '';
        foreach ($reponse->content as $bloc) {
            if ($bloc->type === 'text') {
                $texte .= $bloc->text;
            }
        }

        return [
            'reponse' => $texte !== '' ? $texte : "Je n'ai pas pu répondre à cette question avec les données disponibles.",
            'questions_posees' => array_values(array_unique($questionsPosees)),
        ];
    }

    private function systeme(): string
    {
        return "Tu es l'assistant chiffres d'une application de gestion commerciale, pour la boutique actuellement ".
            "connectée. Tu réponds UNIQUEMENT en appelant les outils fournis ; tu n'inventes jamais de chiffre et tu ".
            "ne génères jamais de requête SQL. Si aucun outil ne correspond à la question posée, dis-le clairement et ".
            "propose une des questions que tu peux traiter. Réponds en français, de façon brève et directe (quelques ".
            "phrases maximum). Si un outil répond que l'utilisateur n'a pas le droit de voir les prix d'achat ou les ".
            "marges, transmets ce refus tel quel, sans contourner la restriction.";
    }

    /** @return array<int, array<string, mixed>> */
    private function outils(): array
    {
        return array_map(fn (string $cle, string $libelle) => [
            'name' => $cle,
            'description' => $libelle,
            'inputSchema' => ['type' => 'object', 'properties' => [], 'required' => []],
        ], array_keys(AssistantChiffres::QUESTIONS), array_values(AssistantChiffres::QUESTIONS));
    }
}
