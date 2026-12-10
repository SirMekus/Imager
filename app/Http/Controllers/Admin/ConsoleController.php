<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConsoleRun;
use App\Services\ConsoleCommands;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Admin page for running artisan commands on hosts without shell access.
 * Guarded by the run-console-commands gate and password confirmation
 * (see routes/web.php).
 */
class ConsoleController extends Controller
{
    private const HISTORY = 20;

    public function index(ConsoleCommands $commands): Response
    {
        $recording = ConsoleCommands::canRecord();

        $runs = ! $recording ? collect() : ConsoleRun::query()
            ->with('user:id,name')
            ->latest('id')
            ->limit(self::HISTORY)
            ->get()
            ->map(fn (ConsoleRun $run): array => $this->present($run));

        // A run that couldn't be saved (no table yet) is passed along once
        // through the session, so its output still shows.
        $unsaved = session('console.unsaved');
        if (is_array($unsaved)) {
            $runs->prepend($unsaved);
        }

        return Inertia::render('admin/Console', [
            'presets' => $commands->presets(),
            'runs' => $runs->values(),
            'recording' => $recording,
        ]);
    }

    public function run(Request $request, ConsoleCommands $commands): RedirectResponse
    {
        $presetKeys = array_column($commands->presets(), 'key');

        $validated = $request->validate([
            'preset' => ['nullable', 'required_without:command', 'string', Rule::in($presetKeys)],
            'command' => ['nullable', 'required_without:preset', 'string', 'max:500'],
        ]);

        try {
            $run = isset($validated['preset'])
                ? $commands->runPreset($validated['preset'], $request->user())
                : $commands->runCustom($validated['command'], $request->user());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['command' => $e->getMessage()]);
        }

        if (! $run->exists) {
            session()->flash('console.unsaved', $this->present($run));
        }

        Inertia::flash('toast', $run->succeeded()
            ? ['type' => 'success', 'message' => "Ran {$run->command}"]
            : ['type' => 'error', 'message' => "{$run->command} failed with exit code {$run->exit_code}"]);

        return to_route('admin.console');
    }

    /**
     * @return array{id: int|null, command: string, exit_code: int, output: string, duration_ms: int, user: string|null, created_at: string}
     */
    private function present(ConsoleRun $run): array
    {
        return [
            'id' => $run->id,
            'command' => $run->command,
            'exit_code' => $run->exit_code,
            'output' => $run->output,
            'duration_ms' => $run->duration_ms,
            'user' => $run->exists ? $run->user?->name : request()->user()?->name,
            'created_at' => ($run->created_at ?? now())->toIso8601String(),
        ];
    }
}
