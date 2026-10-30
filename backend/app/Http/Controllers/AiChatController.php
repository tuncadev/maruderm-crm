<?php

namespace App\Http\Controllers;

use App\AiChatClient;
use App\AiWorkspace;
use App\AnthropicChat;
use App\Models\AiIntegration;
use App\OpenAiChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiChatController extends Controller
{
    /** Providers with a streaming chat client, in dock order. Gemini joins once its client exists. */
    private const CLIENTS = ['anthropic' => AnthropicChat::class, 'openai' => OpenAiChat::class];

    public function show(): JsonResponse
    {
        return response()->json(array_map(function (string $provider): array {
            $integration = $this->integration($provider);

            return [
                'provider' => $provider,
                'available' => $integration !== null,
                'model' => $integration?->settings['model'] ?? null,
                'instructionsApplied' => (bool) ($integration?->settings['apply_instructions'] ?? false),
                'fileTools' => AiWorkspace::fromConfig() !== null,
            ];
        }, array_keys(self::CLIENTS)));
    }

    public function send(Request $request): StreamedResponse|JsonResponse
    {
        $data = $request->validate([
            'provider' => ['sometimes', 'string', 'in:'.implode(',', array_keys(self::CLIENTS))],
            'messages' => ['required', 'array', 'min:1', 'max:40'],
            'messages.*' => ['required', 'array:role,content'],
            'messages.*.role' => ['required', 'string', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:8000'],
        ]);
        $messages = array_values($data['messages']);
        if ($messages[0]['role'] !== 'user' || end($messages)['role'] !== 'user') {
            return response()->json(['message' => 'ai_chat_invalid_order'], 422);
        }
        $provider = $data['provider'] ?? 'anthropic';
        $integration = $this->integration($provider);
        if ($integration === null) {
            return response()->json(['message' => 'ai_chat_unavailable'], 409);
        }
        // Metadata only: conversation text never enters the audit log.
        DB::table('staff_events')->insert([
            'actor_id' => $request->user()->id, 'user_id' => $request->user()->id, 'action' => 'ai_chat_message',
            'metadata' => json_encode(['provider' => $provider, 'model' => $integration->settings['model'], 'turns' => count($messages)]),
            'created_at' => now(),
        ]);

        /** @var AiChatClient $chat */
        $chat = app(self::CLIENTS[$provider]);

        $workspace = AiWorkspace::fromConfig();
        $actorId = $request->user()->id;

        return response()->stream(function () use ($chat, $integration, $messages, $workspace, $actorId): void {
            $chat->stream($integration, $messages, function (array $event): void {
                echo 'data: '.json_encode($event, JSON_UNESCAPED_UNICODE)."\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            }, $workspace, $actorId);
        }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-store, private', 'X-Accel-Buffering' => 'no']);
    }

    private function integration(string $provider): ?AiIntegration
    {
        $integration = AiIntegration::find($provider);

        return $integration?->enabled && $integration->getRawOriginal('api_key') !== null && ($integration->settings['model'] ?? '') !== ''
            ? $integration : null;
    }
}
