<?php

namespace App\Actions\Boards;

use App\Models\BoardTemplate;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;

class CreateBoardTemplate
{
    use AsAction;

    /**
     * Create a personal board template.
     *
     * @param  array{name: string, description?: string|null, template_data: array{columns: array<int, array<string, mixed>>}}  $data
     */
    public function handle(User $creator, array $data): BoardTemplate
    {
        return BoardTemplate::create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'created_by' => $creator->id,
            'template_data' => $data['template_data'],
        ]);
    }
}
