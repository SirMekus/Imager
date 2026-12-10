<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ImageStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminImageResource;
use App\Models\ImageLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every user's generations, read-only. Admins can look but never create,
 * retry or change anything; those routes stay behind the not-admin
 * middleware.
 */
class GenerationController extends Controller
{
    private const PER_PAGE = 24;

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ImageStatus::class)],
            'search' => ['nullable', 'string', 'max:200'],
        ]);

        $query = ImageLog::query()
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['search'] ?? null, function (Builder $q, string $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $q) => $q
                    ->where('prompt', 'like', $like)
                    ->orWhere('reference', $search)
                    ->orWhereHas('user', fn (Builder $u) => $u
                        ->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)));
            });

        return Inertia::render('admin/generations/Index', [
            'generations' => AdminImageResource::collection(
                (clone $query)->with(['media', 'user'])->latest('id')->paginate(self::PER_PAGE)->withQueryString(),
            ),
            'filters' => [
                'status' => $filters['status'] ?? null,
                'search' => $filters['search'] ?? null,
            ],
            'statuses' => array_column(ImageStatus::cases(), 'value'),
            'hasInFlight' => ImageLog::query()->inFlight()->exists(),
        ]);
    }

    public function show(ImageLog $imageLog): Response
    {
        return Inertia::render('admin/generations/Show', [
            'generation' => new AdminImageResource($imageLog->load(['media', 'user'])),
        ]);
    }
}
