<?php

namespace App\Http\Controllers;

use App\Erp\Signature;
use App\Updates\Updater;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Banij telling the shop to look for an update (D49). It says nothing about what
 * to install: the shop asks for that itself. Signed with the store's own token,
 * as the shop's calls to Banij are, fresh, and used once.
 */
class UpdateController extends Controller
{
    private const HEADER = '/^Banij-HMAC-SHA256 Credential=([A-Za-z0-9_]{1,64}), Signature=([0-9a-f]{64})$/';

    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->isFromBanij($request)) {
            return response()->json(['error' => 'unauthenticated'], 401);
        }

        // The work must not end with the caller (LiteSpeed and some PHP-FPM
        // setups stop a script whose caller has gone).
        ignore_user_abort(true);

        // Banij says it waits on the line: the work is done before the answer,
        // so nothing is left to run afterwards, which shared hosting may stop.
        if ((int) $request->header('X-Banij-Wait', '0') >= (int) config('updates.seconds_per_run') + 10) {
            return $this->whileBanijWaits();
        }

        // An older Banij hangs up at once: the work comes after the answer.
        app()->terminating(static fn () => app(Updater::class)->run());

        return response()->json(['version' => Updater::version()], 202);
    }

    private function whileBanijWaits(): JsonResponse
    {
        $updater = app(Updater::class)->whenLeaving(static function (): void {
            // The code on disk is the new version now: answer without loading any
            // more of it, and end. Banij asks again for the rest.
            if (! headers_sent()) {
                http_response_code(200);
                header('Content-Type: application/json');
            }

            echo json_encode(['version' => Updater::version(), 'more' => true]);

            exit;
        });

        $updater->run();

        return response()->json(['version' => Updater::version(), 'more' => $updater->isUnderWay()]);
    }

    private function isFromBanij(Request $request): bool
    {
        $id = (string) config('erp.store_id');
        $token = (string) config('erp.store_token');
        $timestamp = (string) $request->header('X-Banij-Timestamp');
        $nonce = (string) $request->header('X-Banij-Nonce');

        if ($id === '' || $token === '' || preg_match(self::HEADER, (string) $request->header('Authorization'), $given) !== 1
            || ! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300
            || preg_match('/^[0-9a-f-]{36}$/', $nonce) !== 1) {
            return false;
        }

        $canonical = Signature::canonical('POST', '/banij/update', '', $timestamp, $nonce, (string) $request->getContent());

        return hash_equals($id, $given[1])
            && hash_equals(Signature::sign($token, $canonical), $given[2])
            && Cache::add('banij-update:'.$nonce, true, 900);
    }
}
