<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\AdminController;
use App\Models\AiAstrologer;
use App\Models\AiAstrologerExpertise;
use App\Models\AiChatSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AiAstrologerController extends AdminController
{
    public function __construct()
    {
        parent::__construct();

        $this->middleware(function (Request $request, $next) {
            $user = $request->user();
            abort_unless($user->isSuperAdmin() || $user->isEmployee(), 403);

            return $next($request);
        });
    }

    public function getIndex()
    {
        $astrologers = AiAstrologer::orderBy('name')->get(['id', 'name']);

        return view('admin.ai_astrologers.index', compact('astrologers'));
    }

    public function getList(Request $request)
    {
        $status = $request->input('status');
        $astrologerId = $request->integer('astrologer_id');
        $list = AiAstrologer::query()
            ->select('id', 'name', 'slug', 'gender', 'image', 'chat_price', 'experience', 'education', 'status')
            ->with(['expertises' => fn ($query) => $query
                ->where('status', true)
                ->select('id', 'ai_astrologer_id', 'name', 'relevant_chart')
                ->orderBy('id')])
            ->when($astrologerId > 0, fn ($query) => $query->whereKey($astrologerId))
            ->when(in_array($status, ['0', '1'], true), fn ($query) => $query->where('status', $status))
            ->when($request->missing('order.0.column'), fn ($query) => $query->latest('id'));

        return \DataTables::of($list)
            ->editColumn('image', fn (AiAstrologer $astrologer) => $astrologer->imageUrl())
            ->addColumn('expertise_details', fn (AiAstrologer $astrologer) => view(
                'admin.ai_astrologers.expertise_details',
                ['expertises' => $astrologer->expertises]
            )->render())
            ->removeColumn('expertises')
            ->rawColumns(['expertise_details'])
            ->make(true);
    }

    public function getCreate()
    {
        return view('admin.ai_astrologers.create', [
            'astrologer' => new AiAstrologer(['chat_price' => 0, 'status' => true]),
            'expertiseNames' => $this->getExpertiseNames(),
        ]);
    }

    public function getChatSettings(Request $request)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        return view('admin.ai_astrologers.chat_settings', ['settings' => AiChatSetting::current()]);
    }

    public function postChatSettings(Request $request)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $attributes = $request->validate([
            'free_messages' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'minimum_start_balance' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'idle_timeout_seconds' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ]);

        AiChatSetting::saveCurrent($attributes);

        return response()->json(['message' => 'AI chat settings updated successfully.']);
    }

    public function getSlugPreview(Request $request, ?AiAstrologer $astrologer = null)
    {
        $attributes = $request->validate(['name' => ['required', 'string', 'max:255']]);

        return response()->json([
            'slug' => $this->slugForName($attributes['name'], $astrologer ?? new AiAstrologer()),
        ]);
    }

    public function postCreate(Request $request)
    {
        $astrologer = $this->saveAstrologer($request, new AiAstrologer());

        return response()->json([
            'message' => 'AI astrologer created successfully.',
            'astrologer' => $astrologer->only('id', 'name'),
        ], 201);
    }

    public function getUpdate(AiAstrologer $astrologer)
    {
        $astrologer->load(['expertises' => fn ($query) => $query->where('status', true)->orderBy('id')]);

        return view('admin.ai_astrologers.update', [
            'astrologer' => $astrologer,
            'expertiseNames' => $this->getExpertiseNames(),
        ]);
    }

    public function postUpdate(Request $request, AiAstrologer $astrologer)
    {
        $astrologer = $this->saveAstrologer($request, $astrologer);

        return response()->json([
            'message' => 'AI astrologer updated successfully.',
            'astrologer' => $astrologer->only('id', 'name'),
        ]);
    }

    private function getExpertiseNames()
    {
        return AiAstrologerExpertise::query()->where('status', true)->distinct()->orderBy('name')->pluck('name');
    }

    private function saveAstrologer(Request $request, AiAstrologer $astrologer): AiAstrologer
    {
        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'chat_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'experience' => ['nullable', 'string', 'max:255'],
            'education' => ['nullable', 'string', 'max:255'],
            'about' => ['nullable', 'string'],
            'status' => ['required', 'boolean'],
            'expertises' => ['sometimes', 'array'],
            'expertises.*' => ['array:id,name,relevant_chart,charts_present'],
            'expertises.*.id' => $astrologer->exists
                ? ['nullable', 'integer', 'distinct', Rule::exists('ai_astrologer_expertises', 'id')
                    ->where('ai_astrologer_id', $astrologer->getKey())]
                : ['prohibited'],
            'expertises.*.name' => ['nullable', 'required_with:expertises.*.id', 'string', 'max:255'],
            'expertises.*.charts_present' => ['sometimes', 'boolean'],
            'expertises.*.relevant_chart' => ['sometimes', 'nullable', 'array'],
            'expertises.*.relevant_chart.*' => ['required', 'string', Rule::in(array_keys(config('astrology.charts', [])))],
            'removed_expertise_ids' => $astrologer->exists ? ['sometimes', 'array'] : ['prohibited'],
            'removed_expertise_ids.*' => ['required', 'integer', 'distinct', Rule::exists('ai_astrologer_expertises', 'id')
                ->where('ai_astrologer_id', $astrologer->getKey())],
        ], [], [
            'expertises.*.name' => 'expertise name',
            'expertises.*.id' => 'expertise',
            'expertises.*.relevant_chart.*' => 'relevant chart',
        ]);

        $image = $attributes['image'] ?? null;
        $expertises = $attributes['expertises'] ?? [];
        $removedExpertiseIds = $attributes['removed_expertise_ids'] ?? [];
        unset($attributes['image'], $attributes['expertises'], $attributes['removed_expertise_ids']);

        $imagePath = null;
        if ($image) {
            $imagePath = $image->store('aiAstrologers', 'public');
            if ($imagePath === false) {
                throw ValidationException::withMessages(['image' => 'The image could not be saved. Please try again.']);
            }

            $attributes['image'] = $imagePath;
        }

        try {
            return DB::transaction(function () use ($astrologer, $attributes, $expertises, $removedExpertiseIds) {
                if ($astrologer->exists) {
                    $astrologer = AiAstrologer::lockForUpdate()->findOrFail($astrologer->getKey());
                }

                $attributes['slug'] = $this->slugForName($attributes['name'], $astrologer);
                $astrologer->fill($attributes)->save();
                if ($removedExpertiseIds) {
                    $astrologer->expertises()->whereKey($removedExpertiseIds)->update(['status' => false]);
                }
                $this->saveExpertises($astrologer, $expertises);

                return $astrologer;
            });
        } catch (\Throwable $exception) {
            if ($imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $exception;
        }
    }

    private function saveExpertises(AiAstrologer $astrologer, array $expertises): void
    {
        foreach ($expertises as $index => $attributes) {
            $name = $attributes['name'] ?? null;
            $details = ['name' => $name];

            if (!empty($attributes['charts_present']) || array_key_exists('relevant_chart', $attributes)) {
                $charts = array_values(array_unique($attributes['relevant_chart'] ?? []));
                $details['relevant_chart'] = $charts ?: null;
            }

            if ($name === null) {
                if (!empty($details['relevant_chart'])) {
                    throw ValidationException::withMessages(["expertises.$index.name" => 'Enter the expertise name for the selected charts.']);
                }

                continue;
            }

            if (isset($attributes['id'])) {
                $expertise = $astrologer->expertises()->where('status', true)->find($attributes['id']);
                if (!$expertise) {
                    throw ValidationException::withMessages(["expertises.$index.name" => 'This expertise is no longer linked to this astrologer.']);
                }

                $expertise->update($details);
                continue;
            }

            $existing = $astrologer->expertises()->where('status', true)->where('name', $name)->first();
            if ($existing) {
                if (!empty($details['relevant_chart']) && array_diff($details['relevant_chart'], (array) $existing->relevant_chart)) {
                    throw ValidationException::withMessages(["expertises.$index.name" => 'Edit the existing expertise to change its charts.']);
                }

                continue;
            }

            $details['slug'] = $this->uniqueSlug($name, AiAstrologerExpertise::query(), 'expertise');
            $astrologer->expertises()->create($details);
        }
    }

    private function slugForName(string $name, AiAstrologer $astrologer): string
    {
        if ($astrologer->name === $name) {
            return $astrologer->slug;
        }

        $query = AiAstrologer::query()
            ->when($astrologer->exists, fn ($query) => $query->whereKeyNot($astrologer->getKey()));

        return $this->uniqueSlug($name, $query, 'ai-astrologer');
    }

    private function uniqueSlug(string $name, Builder $query, string $fallback): string
    {
        $base = Str::slug($name) ?: $fallback;
        $slug = rtrim(Str::substr($base, 0, 255), '-');

        for ($number = 2; (clone $query)->where('slug', $slug)->exists(); $number++) {
            $suffix = '-' . $number;
            $slug = rtrim(Str::substr($base, 0, 255 - strlen($suffix)), '-') . $suffix;
        }

        return $slug;
    }
}
