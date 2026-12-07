<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\AdminController;
use App\Models\AiAstrologer;
use App\Models\AiChatSetting;
use Illuminate\Http\Request;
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
            ->when($astrologerId > 0, fn ($query) => $query->whereKey($astrologerId))
            ->when(in_array($status, ['0', '1'], true), fn ($query) => $query->where('status', $status))
            ->when($request->missing('order.0.column'), fn ($query) => $query->latest('id'));

        return \DataTables::of($list)
            ->editColumn('image', fn (AiAstrologer $astrologer) => $astrologer->imageUrl())
            ->make(true);
    }

    public function getCreate()
    {
        return view('admin.ai_astrologers.create', [
            'astrologer' => new AiAstrologer(['chat_price' => 0, 'status' => true]),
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
        $astrologer = new AiAstrologer();
        $this->saveAstrologer($request, $astrologer);

        return response()->json([
            'message' => 'AI astrologer created successfully.',
            'astrologer' => $astrologer->only('id', 'name'),
        ], 201);
    }

    public function getUpdate(AiAstrologer $astrologer)
    {
        return view('admin.ai_astrologers.update', compact('astrologer'));
    }

    public function postUpdate(Request $request, AiAstrologer $astrologer)
    {
        $this->saveAstrologer($request, $astrologer);

        return response()->json([
            'message' => 'AI astrologer updated successfully.',
            'astrologer' => $astrologer->only('id', 'name'),
        ]);
    }

    private function saveAstrologer(Request $request, AiAstrologer $astrologer): void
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
        ]);

        $attributes['slug'] = $this->slugForName($attributes['name'], $astrologer);

        $image = $attributes['image'] ?? null;
        unset($attributes['image']);

        $imagePath = null;
        if ($image) {
            $imagePath = $image->store('aiAstrologers', 'public');
            if ($imagePath === false) {
                throw ValidationException::withMessages(['image' => 'The image could not be saved. Please try again.']);
            }

            $attributes['image'] = $imagePath;
        }

        try {
            $astrologer->fill($attributes)->save();
        } catch (\Throwable $exception) {
            if ($imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $exception;
        }
    }

    private function slugForName(string $name, AiAstrologer $astrologer): string
    {
        if ($astrologer->name === $name) {
            return $astrologer->slug;
        }

        $base = Str::slug($name) ?: 'ai-astrologer';
        $slug = rtrim(Str::substr($base, 0, 255), '-');
        $query = AiAstrologer::query()
            ->when($astrologer->exists, fn ($query) => $query->whereKeyNot($astrologer->getKey()));

        for ($number = 2; (clone $query)->where('slug', $slug)->exists(); $number++) {
            $suffix = '-' . $number;
            $slug = rtrim(Str::substr($base, 0, 255 - strlen($suffix)), '-') . $suffix;
        }

        return $slug;
    }
}
