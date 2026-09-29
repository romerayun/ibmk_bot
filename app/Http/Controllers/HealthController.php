<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use DateTime;
use DateTimeZone;

class HealthController extends Controller
{
    public function status(): JsonResponse
    {
        $dbOk = false;
        $dbError = null;

        try {
            DB::selectOne('SELECT 1');
            $dbOk = true;
        } catch (\Throwable $e) {
            $dbError = $e->getMessage();
        }

        $tzName = (string)config('bot.timezone', 'Asia/Irkutsk');
        $irkutskTime = (new DateTime('now', new DateTimeZone($tzName)))->format('Y-m-d H:i:s P');

        return response()->json([
            'service' => 'IBMK MAX Schedule Bot (Laravel)',
            'status' => $dbOk ? 'healthy' : 'degraded',
            'database_connected' => $dbOk,
            'database_error' => $dbError,
            'irkutsk_time' => $irkutskTime,
            'timezone' => $tzName,
            'mailing_time' => config('bot.mailing_time', '19:00'),
        ], $dbOk ? 200 : 503);
    }
}
