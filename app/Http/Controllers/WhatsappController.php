<?php

namespace App\Http\Controllers;

use App\Automations\Engine;
use App\Enums\ConnectionKind;
use App\Jobs\SyncWhatsapp;
use App\Messaging\WhatsappInbox;
use App\Models\Connection;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Called by Meta only. The address decides the seller, and the seller's own secret proves the sender. */
class WhatsappController
{
    /** Meta checks the address when the seller saves it. */
    public function verify(Request $request, string $publicId, Tenant $tenant, Engine $engine): Response
    {
        $connection = $this->connection($publicId);
        $code = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');
        abort_unless($request->query('hub_mode') === 'subscribe' && is_string($code) && is_string($challenge) && hash_equals($connection->credentials['check'], $code), 403);

        $tenant->run($connection->seller_id, function () use ($connection, $engine) {
            $connection->listens();
            if ($connection->usable()) {
                SyncWhatsapp::dispatch($connection->seller_id);
                $engine->resumeBlocked();
            }
        });

        return response($challenge)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request, string $publicId, Tenant $tenant, WhatsappInbox $inbox): JsonResponse
    {
        $connection = $this->connection($publicId);
        $signature = 'sha256='.hash_hmac('sha256', $request->getContent(), $connection->credentials['secret']);

        return $tenant->run($connection->seller_id, function () use ($request, $connection, $signature, $inbox) {
            if (! hash_equals($signature, (string) $request->header('X-Hub-Signature-256'))) {
                // Without a word to the seller, every answer would be lost in silence.
                $request->hasHeader('X-Hub-Signature-256') && $connection->problem === null && $connection->verified_at !== null && $connection->failed('wa_secret');

                return response()->json(['error' => 'bad_signature'], 401);
            }
            $connection->problem === 'wa_secret' && $connection->succeeded();
            $news = json_decode($request->getContent(), true);
            is_array($news) && $inbox->read($connection, $news);

            return response()->json(['received' => true]);
        });
    }

    private function connection(string $publicId): Connection
    {
        $connection = Connection::withoutGlobalScope('seller')->where('public_id', $publicId)->where('kind', ConnectionKind::Whatsapp)->firstOrFail();
        // Disconnected: nobody can prove who they are.
        abort_unless($connection->hasAccess(), 404);

        return $connection;
    }
}
