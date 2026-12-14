<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Boards\CreateBoardFromTemplate;
use App\Actions\Boards\CreateBoardTemplate;
use App\Actions\Boards\CreateBoardTemplateFromBoard;
use App\Actions\Boards\DeleteBoardTemplate;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\BoardTemplate;
use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BoardTemplateController extends Controller
{
    public function index(): JsonResponse
    {
        $templates = BoardTemplate::with('creator:id,name')
            ->where('created_by', auth()->id())
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $templates]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'template_data' => ['required', 'array'],
            'template_data.columns' => ['required', 'array', 'min:1'],
            'template_data.columns.*.name' => ['required', 'string'],
            'template_data.columns.*.color' => ['required', 'string'],
            'template_data.columns.*.wip_limit' => ['nullable', 'integer'],
            'template_data.columns.*.is_done_column' => ['required', 'boolean'],
        ]);

        $template = CreateBoardTemplate::run($request->user(), $validated);

        return response()->json(['data' => $template->load('creator:id,name')], 201);
    }

    public function destroy(BoardTemplate $boardTemplate): JsonResponse
    {
        abort_unless(
            $boardTemplate->created_by === auth()->id() || auth()->user()->is_admin,
            403,
        );

        DeleteBoardTemplate::run($boardTemplate);

        return response()->json(null, 204);
    }

    /**
     * Snapshot a board's columns into a new reusable board template.
     */
    public function createFromBoard(Request $request, Team $team, Board $board): JsonResponse
    {
        $this->authorize('view', $board);

        // Idempotent, like the web endpoint: a repeat submit (double-click,
        // retry) with unchanged columns returns the existing template (200)
        // instead of creating a duplicate.
        $template = CreateBoardTemplateFromBoard::run($board, $request->user());

        return response()->json(
            ['data' => $template->load('creator:id,name')],
            $template->wasRecentlyCreated ? 201 : 200,
        );
    }

    /**
     * Create a new board on the team from a board template.
     */
    public function createBoard(Request $request, Team $team, BoardTemplate $boardTemplate): JsonResponse
    {
        $this->authorize('update', $team);

        abort_unless(
            $boardTemplate->created_by === auth()->id() || auth()->user()->is_admin,
            403,
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $board = CreateBoardFromTemplate::run($team, $boardTemplate, $validated);

        return response()->json(['data' => $board], 201);
    }
}
