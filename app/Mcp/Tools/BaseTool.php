<?php

namespace App\Mcp\Tools;

use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

abstract class BaseTool extends Tool
{
    protected function result(array $data): Response
    {
        return Response::json($data);
    }

    protected function failure(string $message): Response
    {
        return Response::error($message);
    }

    protected function owner(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User && $user->is_owner ? $user : null;
    }
}
