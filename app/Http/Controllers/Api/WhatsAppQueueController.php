<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppMessage;
use App\Services\WhatsApp;
use App\Services\WhatsAppAgent;
use App\Services\WhatsAppSchedule;
use Illuminate\Http\Request;

class WhatsAppQueueController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeMacro($request);
        $limit = max(1, min(50, (int) $request->query('limit', 10)));
        WhatsAppSchedule::tick('makro');

        return response()->json([
            'messages' => WhatsApp::claim($limit)->map(fn (WhatsAppMessage $m) => [
                'id' => $m->id,
                'to' => $m->recipient,
                'message' => $m->body,
            ])->values(),
        ]);
    }

    public function sent(Request $request, string $message)
    {
        $this->authorizeMacro($request);
        $message = WhatsAppMessage::findOrFail($message);
        WhatsApp::markSent($message);

        return response()->json(['ok' => true]);
    }

    public function failed(Request $request, string $message)
    {
        $this->authorizeMacro($request);
        $message = WhatsAppMessage::findOrFail($message);
        $error = (string) $request->input('error', 'tidak diketahui');
        WhatsApp::markFailed($message, $error);

        return response()->json(['ok' => true, 'status' => $message->fresh()->status]);
    }

    public function agent(Request $request)
    {
        $this->authorizeMacro($request);
        $validated = $request->validate([
            'state' => ['required', 'string', 'max:20'],
            'qr' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:30'],
            'name' => ['nullable', 'string', 'max:100'],
            'groups' => ['nullable', 'array', 'max:300'],
            'version' => ['nullable', 'string', 'max:20'],
            'memory_mb' => ['nullable', 'integer', 'min:0'],
        ]);

        $command = WhatsAppAgent::report($validated + ['groups' => $request->input('groups', [])]);
        if ($validated['state'] === 'connected') {
            WhatsAppSchedule::tick('agen');
        }

        return response()->json(['command' => $command]);
    }

    private function authorizeMacro(Request $request): void
    {
        abort_unless(WhatsApp::tokenValid($request->bearerToken() ?? $request->header('X-Api-Key')), 401, 'Token makro salah atau belum dibuat.');
    }
}
