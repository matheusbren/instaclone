<?php

namespace App\Http\Controllers;

use App\Http\Resources\PostResource;
use App\Services\FeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeedController extends Controller
{
    public function __construct(private readonly FeedService $feedService) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['per_page' => 'sometimes|integer|min:1|max:50']);

        $paginator = $this->feedService->getFeed($request->user(), $request->integer('per_page', 15));

        return response()->json([
            'items' => PostResource::collection($paginator->items()),
            'next_cursor' => $paginator->nextCursor()?->encode(),
        ]);
    }
}
