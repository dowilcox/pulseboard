<?php

namespace App\Http\Controllers;

use App\Actions\Teams\CreateLabel;
use App\Actions\Teams\DeleteLabel;
use App\Actions\Teams\UpdateLabel;
use App\Http\Requests\StoreLabelRequest;
use App\Models\Label;
use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;

class LabelController extends Controller
{
    public function index(Team $team): JsonResponse
    {
        $this->authorize('view', $team);

        return response()->json($team->labels()->orderBy('name')->get());
    }

    public function store(StoreLabelRequest $request, Team $team): RedirectResponse
    {
        $this->authorize('update', $team);

        $label = CreateLabel::run($team, $request->validated());

        return Redirect::back()->with('success', "Label “{$label->name}” created.");
    }

    public function update(Request $request, Team $team, Label $label): RedirectResponse
    {
        $this->authorize('update', $team);
        abort_unless($label->team_id === $team->id, 404);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:50'],
            'color' => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $label = UpdateLabel::run($label, $validated);

        return Redirect::back()->with('success', "Label “{$label->name}” updated.");
    }

    public function destroy(Team $team, Label $label): RedirectResponse
    {
        $this->authorize('update', $team);
        abort_unless($label->team_id === $team->id, 404);

        $name = $label->name;
        DeleteLabel::run($label);

        return Redirect::back()->with('success', "Label “{$name}” deleted.");
    }
}
