<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Services\WebhookHandler;

class WebhookController extends Controller
{
    private WebhookHandler $handler;

    public function __construct(WebhookHandler $handler)
    {
        $this->handler = $handler;
    }

    public function handle(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $headers = $request->headers->all();

        $result = $this->handler->handleRequest($rawBody, $headers);

        return response()->json($result['body'], $result['status_code']);
    }
}
