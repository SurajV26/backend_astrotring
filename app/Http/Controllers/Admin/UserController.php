<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\AdminController;
use App\Exports\UsersExport;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\CallSession;
use App\Models\AiChatSession;
use App\Models\AiChatMessage;
use App\Models\AiChatSetting;
use App\Models\AiChatTransaction;
use App\Models\AiAstrologer;
use App\Models\AiAstrologerExpertise;
use App\Models\ChatSession;
use App\Models\AstrologerReview;
use App\Models\Review;
use App\Models\Country;
use App\Models\State;
use App\Models\City;
use App\Models\PinCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class UserController extends AdminController
{
    public function getIndex()
    {
        return view('admin.users.index');
    }

    // public function getList(Request $request)
    // {
    //     $list = User::where("type", "user")
    //         ->when($request->user_id !== null && $request->user_id !== "", fn($q) => $q->where("id", $request->user_id))
    //         ->when($request->status !== null && $request->status !== "", fn($q) => $q->where("status", $request->status))
    //         ->orderByDesc("id");

    //     return \DataTables::of($list)
    //         ->addColumn('code_name', function ($row) {
    //             return '[ <b>'.e($row->code).'</b> ]<br>'.e($row->name);
    //         })
    //         ->addColumn("wallet", function ($u) {
    //             $wallet = $u->wallet->balance ?? 0;
    //             return "₹ " . number_format($wallet, 2);
    //         })
    //         ->rawColumns(["code_name", "wallet"])
    //         ->make(true);
    // }
    public function getList(Request $request)
    {
        $freeLimit = AiChatSetting::current()->free_messages;
        $list = $this->withAiUsage(User::query()->with('wallet:id,user_id,balance'))
            ->where('type', 'user')

            ->when(
                $request->user_id !== null && $request->user_id !== '',
                fn($q) => $q->where('id', $request->user_id)
            )

            ->when(
                $request->status !== null && $request->status !== '',
                fn($q) => $q->where('status', $request->status)
            )

            ->when(
                $request->from_date !== null && $request->from_date !== '',
                fn($q) => $q->whereDate(
                    'date_of_joining',
                    '>=',
                    $request->from_date
                )
            )

            ->when(
                $request->to_date !== null && $request->to_date !== '',
                fn($q) => $q->whereDate(
                    'date_of_joining',
                    '<=',
                    $request->to_date
                )
            )

            ->orderByDesc('id');

        $list = match ($request->input('ai_activity')) {
            'none' => $list->whereDoesntHave('freeAiChatQuestions')->whereDoesntHave('paidAiChatQuestions'),
            'free_only' => $list->whereHas('freeAiChatQuestions')->whereDoesntHave('paidAiChatQuestions'),
            'paid' => $list->whereHas('paidAiChatQuestions'),
            default => $list,
        };

        return \DataTables::of($list)

            ->addColumn('code_name', function ($row) {
                return '[ <b>' . e($row->code) . '</b> ]<br>' . e($row->name);
            })

            ->addColumn('wallet', function ($u) {
                $wallet = $u->wallet->balance ?? 0;

                return '₹ ' . number_format($wallet, 2);
            })
            ->addColumn('ai_usage', fn (User $user) => $this->aiUsage($user, $freeLimit))

            ->rawColumns([
                'code_name',
                'wallet'
            ])

            ->make(true);
    }

    private function withAiUsage(Builder $query): Builder
    {
        return $query->withCount([
            'aiChatSessions as ai_session_count',
            'freeAiChatQuestions as ai_free_used',
            'paidAiChatQuestions as ai_paid_questions',
        ])->withSum('aiChatSessions as ai_paid_amount', 'total_amount');
    }

    private function aiUsage(User $user, int $freeLimit): array
    {
        $freeUsed = (int) $user->ai_free_used;
        $paidQuestions = (int) $user->ai_paid_questions;
        $activity = match (true) {
            $paidQuestions > 0 => 'paid',
            $freeUsed > 0 => 'free_only',
            default => 'none',
        };

        return [
            'activity' => $activity,
            'free_used' => $freeUsed,
            'free_limit' => $freeLimit,
            'paid_questions' => $paidQuestions,
            'paid_amount' => (float) $user->ai_paid_amount,
            'sessions_count' => (int) $user->ai_session_count,
            'wallet_balance' => $user->wallet?->balance,
        ];
    }

    public function getCreate(Request $request)
    {

        return view('admin.users.create');
    }

    public function postCreate(Request $request)
    {
        $validator = \Validator::make($request->all(), [
            "code"     => "required|string|max:255|unique:users,code",
            "name"     => "required|string|max:255",
            "email"    => "required|email|unique:users,email",
            "country_code" => "required|string|max:5",
            "mobile"   => "nullable|digits:10|unique:users,mobile",
            "username" => "required|unique:users,username",
            "password" => "required|min:6|confirmed",

            "dob"         => "nullable|date",
            "birth_time"  => "nullable",
            "birth_place" => "nullable|json",
            "gender"      => "nullable|in:male,female,other",

            "pincode" => "nullable|string|max:10",
            "address" => "nullable|string|max:1000",
            "about"   => "nullable|string|max:2000",

            "country_id" => "nullable|exists:countries,id",
            "state_id"   => "nullable|exists:states,id",
            "city_id"    => "nullable|exists:cities,id",
            "pincode_id" => "nullable|exists:pin_codes,id",

            "profile_image" => "nullable|image|max:4096"
        ]);

        if ($validator->fails()) {
            return response()->json(["message" => $validator->errors()->first()], 422);
        }

        $user = new User;
        $user->type     = "user";
        $user->role_id  = 3;
        $user->code     = $request->code;
        $user->name     = $request->name;
        $user->email    = strtolower($request->email);
        $user->country_code   = $request->country_code;
        $user->mobile   = $request->mobile;
        $user->username = strtolower($request->username);
        $user->password = bcrypt($request->password);

        $user->dob         = $request->dob;
        $user->birth_time  = $request->birth_time;
        $user->birth_place = $request->filled('birth_place')
            ? json_decode($request->birth_place, true)
            : null;
        $user->gender      = $request->gender;

        $user->pincode = $request->pincode;
        $user->address = $request->address;
        $user->about   = $request->about;

        $user->country_id = $request->country_id;
        $user->state_id   = $request->state_id;
        $user->city_id    = $request->city_id;
        $user->pincode_id = $request->pincode_id;

        $user->created_by = auth()->id();
        $user->status     = 1;

        if ($request->hasFile("profile_image")) {
            $user->profile_image = uploadFile("profile_image", 128, 128, "user");
        }

        $user->save();

        // Create wallet for user
        Wallet::create([
            "user_id" => $user->id,
            "balance" => 0,
            "total_earned" => 0
        ]);

        return response()->json(["message" => "User created successfully"]);
    }

    public function getUpdate(Request $request)
    {
        $user = User::with([
            'wallet',
            'reviews.astrologer:id,name,code',
            'aiAstrologerReviews.astrologer:id,name,slug',
        ])->findOrFail($request->id);

        return view('admin.users.update', compact('user'));
    }

    public function postUpdate(Request $request)
    {
        $validator = \Validator::make($request->all(), [

            // =========================
            // USER
            // =========================
            "code" => "required|string|max:255|unique:users,code,{$request->id}",
            "name" => "required|string|max:255",
            "email" => "required|email|unique:users,email,{$request->id}",
            "country_code" => "required|string|max:5",
            "mobile" => "nullable|digits:10|unique:users,mobile,{$request->id}",
            "username" => "required|unique:users,username,{$request->id}",
            "password" => "nullable|min:6|confirmed",

            "dob" => "nullable|date",
            "birth_time" => "nullable",
            "birth_place" => "nullable|json",
            "gender" => "nullable|in:male,female,other",

            "pincode" => "nullable|string|max:10",
            "address" => "nullable|string|max:1000",
            "about" => "nullable|string|max:2000",

            "country_id" => "nullable|exists:countries,id",
            "state_id" => "nullable|exists:states,id",
            "city_id" => "nullable|exists:cities,id",
            "pincode_id" => "nullable|exists:pin_codes,id",

            "profile_image" => "nullable|image|max:4096",

            // =========================
            // WALLET
            // =========================
            "balance" => "nullable|numeric",

            // =========================
            // CALL REVIEWS
            // =========================
            "reviews" => "nullable|array",

            "reviews.*.id" => "nullable|integer|exists:reviews,id",
            "reviews.*.astrologer_id" => "nullable|integer|exists:users,id",
            "reviews.*.rating" => "nullable|integer|between:1,5",
            "reviews.*.review" => "nullable|string|max:5000",
            "reviews.*.delete" => "nullable|boolean",

            // =========================
            // CHAT / AI ASTROLOGER REVIEWS
            // =========================
            "chat_reviews" => "nullable|array",

            "chat_reviews.*.id" => "nullable|integer|exists:astrologer_reviews,id",
            "chat_reviews.*.astrologer_id" => "nullable|integer|exists:ai_astrologers,id",
            "chat_reviews.*.rating" => "nullable|integer|between:1,5",
            "chat_reviews.*.review" => "nullable|string|max:5000",
            "chat_reviews.*.delete" => "nullable|boolean",

            // =========================
            // CHAT REVIEW
            // =========================
            "new_chat_review_astrologer_id" => [
                "nullable",
                "integer",
                "exists:ai_astrologers,id",
            ],

            "new_chat_review_rating" => [
                "nullable",
                "integer",
                "between:1,5",
            ],

            "new_chat_review_text" => [
                "nullable",
                "string",
                "max:5000",
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                "message" => $validator->errors()->first(),
            ], 422);
        }

        /*
        * If one of new chat astrologer/rating is provided,
        * both are required.
        */
        if (
            $request->filled('new_chat_review_astrologer_id') &&
            !$request->filled('new_chat_review_rating')
        ) {
            return response()->json([
                'message' => 'Chat review rating is required.',
            ], 422);
        }

        if (
            $request->filled('new_chat_review_rating') &&
            !$request->filled('new_chat_review_astrologer_id')
        ) {
            return response()->json([
                'message' => 'Chat astrologer is required.',
            ], 422);
        }

        try {

            DB::transaction(function () use ($request) {

                $user = User::with([
                    'wallet',
                    'reviews',
                    'aiAstrologerReviews',
                ])->findOrFail($request->id);

                // =====================================================
                // BASIC USER UPDATE
                // =====================================================

                $user->code = $request->code;
                $user->name = $request->name;
                $user->email = strtolower($request->email);
                $user->country_code = $request->country_code;
                $user->mobile = $request->mobile;
                $user->username = strtolower($request->username);

                if ($request->filled("password")) {
                    $user->password = bcrypt($request->password);
                }

                $user->dob = $request->dob;
                $user->birth_time = $request->birth_time;

                $user->birth_place = $request->filled('birth_place')
                    ? json_decode($request->birth_place, true)
                    : null;

                $user->gender = $request->gender;
                $user->pincode = $request->pincode;
                $user->address = $request->address;
                $user->about = $request->about;

                $user->country_id = $request->country_id;
                $user->state_id = $request->state_id;
                $user->city_id = $request->city_id;
                $user->pincode_id = $request->pincode_id;

                $user->modified_by = auth()->id();

                if ($request->hasFile("profile_image")) {
                    $user->profile_image = uploadFile(
                        "profile_image",
                        128,
                        128,
                        "user",
                        $user->profile_image
                    );
                }

                $user->save();

                // =====================================================
                // WALLET UPDATE
                // =====================================================

                if (!$user->wallet) {

                    $user->wallet()->create([
                        "balance" => $request->balance ?? 0,
                    ]);

                } else {

                    $user->wallet->update([
                        "balance" => $request->balance ?? $user->wallet->balance,
                    ]);
                }

                // =====================================================
                // CALL REVIEWS UPDATE
                // reviews table
                // =====================================================

                if ($request->has("reviews")) {

                    foreach ($request->reviews as $reviewId => $data) {

                        $review = Review::query()
                            ->where("id", $reviewId)
                            ->where("user_id", $user->id)
                            ->first();

                        if (!$review) {
                            continue;
                        }

                        $oldAstrologer = $review->astrologer_id;

                        // Delete call review
                        if (!empty($data["delete"])) {

                            $review->delete();

                            $this->calculateRating($oldAstrologer);

                            continue;
                        }

                        $newAstrologer = $data["astrologer_id"]
                            ?? $review->astrologer_id;

                        /*
                        * Prevent invalid/duplicate call review if needed.
                        */
                        $review->update([
                            "astrologer_id" => $newAstrologer,
                            "rating" => $data["rating"] ?? $review->rating,
                            "review" => $data["review"] ?? $review->review,
                        ]);

                        $this->calculateRating($oldAstrologer);

                        if ($oldAstrologer != $newAstrologer) {
                            $this->calculateRating($newAstrologer);
                        }
                    }
                }

                // =====================================================
                // CALL REVIEW
                // =====================================================

                if (
                    $request->filled("new_review_astrologer_id") &&
                    $request->filled("new_review_rating")
                ) {

                    $newReview = Review::create([
                        "user_id" => $user->id,
                        "astrologer_id" => $request->new_review_astrologer_id,
                        "rating" => $request->new_review_rating,
                        "review" => $request->new_review_text,
                    ]);

                    $this->calculateRating($newReview->astrologer_id);
                }

                // =====================================================
                // CHAT / AI ASTROLOGER REVIEWS UPDATE
                // astrologer_reviews table
                // =====================================================

                if ($request->has("chat_reviews")) {

                    foreach ($request->chat_reviews as $reviewId => $data) {

                        $chatReview = AstrologerReview::query()
                            ->where("id", $reviewId)
                            ->where("user_id", $user->id)
                            ->first();

                        if (!$chatReview) {
                            continue;
                        }

                        /*
                        * Delete chat review.
                        *
                        * We use is_active = false instead of
                        * permanently deleting the record.
                        */
                        if (!empty($data["delete"])) {

                            $chatReview->update([
                                "is_active" => false,
                            ]);

                            continue;
                        }

                        $newAstrologerId = $data["astrologer_id"]
                            ?? $chatReview->astrologer_id;

                        /*
                        * Prevent duplicate active review:
                        *
                        * Same user + same AI astrologer
                        * can have only one active review.
                        */
                        $duplicateReview = AstrologerReview::query()
                            ->where("user_id", $user->id)
                            ->where("astrologer_id", $newAstrologerId)
                            ->where("id", "!=", $chatReview->id)
                            ->where("is_active", true)
                            ->exists();

                        if ($duplicateReview) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                'chat_reviews' => [
                                    'This user already has a review for the selected AI astrologer.',
                                ],
                            ]);
                        }

                        $chatReview->update([
                            "astrologer_id" => $newAstrologerId,
                            "rating" => $data["rating"] ?? $chatReview->rating,
                            "review" => $data["review"] ?? $chatReview->review,
                            "is_active" => true,
                        ]);
                    }
                }

                // =====================================================
                // ADD / UPDATE CHAT REVIEW
                // astrologer_reviews table
                // =====================================================

                if (
                    $request->filled("new_chat_review_astrologer_id") &&
                    $request->filled("new_chat_review_rating")
                ) {

                    $chatReview = AstrologerReview::updateOrCreate(
                        [
                            "user_id" => $user->id,
                            "astrologer_id" => $request->new_chat_review_astrologer_id,
                        ],
                        [
                            "rating" => $request->new_chat_review_rating,
                            "review" => $request->new_chat_review_text,
                            "is_active" => true,
                        ]
                    );
                }
            });

            return response()->json([
                "message" => "User updated successfully",
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {

            return response()->json([
                "message" => $e->validator->errors()->first(),
            ], 422);

        } catch (\Exception $e) {

            \Log::error('USER_UPDATE_ERROR', [
                'user_id' => $request->id,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                "message" => "Something went wrong: " . $e->getMessage(),
            ], 500);
        }
    }

    public function getDelete(Request $request)
    {
        $user = User::findOrFail($request->id);

        $user->delete();

        return response()->json(["message" => "User deleted successfully"]);
    }

    public function getChangeStatus(Request $request)
    {
        $user = User::findOrFail($request->id);
        $user->status = !$user->status;
        $user->save();

        return response()->json(["message" => "User status updated"]);
    }

    public function getView(Request $request, $id)
    {
        $user = $this->withAiUsage(User::with([
            'wallet',
            'reviews.astrologer:id,name,code',
            'aiAstrologerReviews' => function ($query) {
                $query->where('is_active', true)
                    ->with('astrologer:id,name,slug,image')
                    ->latest();
            },
        ]))
            ->where('type', 'user')
            ->findOrFail($id);
        $aiUsage = $this->aiUsage($user, AiChatSetting::current()->free_messages);

        /* ================= CALL SUMMARY ================= */

        $callSummary = DB::table('call_sessions')
            ->where('user_id', $id)
            ->where('status', 'completed')
            ->selectRaw("
                COALESCE(SUM(amount),0) as total_amount,
                COALESCE(SUM(duration),0) as total_duration
            ")
            ->first();

        /* ================= AI CHAT SUMMARY ================= */

        $aiChatSummary = DB::table('ai_chat_sessions')
            ->where('user_id', $id)
            ->selectRaw("
                COUNT(*) as total_sessions,
                COALESCE(SUM(free_messages_used),0) as free_questions,
                COALESCE(SUM(paid_messages),0) as paid_questions,
                COALESCE(SUM(total_amount),0) as total_amount
            ")
            ->first();

        $totalQuestions =
            ($aiChatSummary->free_questions ?? 0)
            +
            ($aiChatSummary->paid_questions ?? 0);

        $totalReplies = DB::table('ai_chat_messages as m')
            ->join('ai_chat_sessions as s', 's.id', '=', 'm.session_id')
            ->where('s.user_id', $id)
            ->where('m.sender', 'assistant')
            ->count();

        $lastChat = DB::table('ai_chat_messages as m')
            ->join('ai_chat_sessions as s', 's.id', '=', 'm.session_id')
            ->where('s.user_id', $id)
            ->latest('m.created_at')
            ->value('m.created_at');

        /* ================= AI CHAT HISTORY ================= */

        $chatHistory = DB::table('ai_chat_sessions as s')
            ->join('ai_astrologers as a', 'a.id', '=', 's.astrologer_id')
            ->join('ai_astrologer_expertises as e', 'e.id', '=', 's.expertise_id')
            ->select([
                DB::raw("'AI CHAT' as type"),
                'a.slug as astrologer_code',
                'a.name as astrologer_name',
                's.started_at',
                's.last_message_at as ended_at',
                DB::raw("0 as duration"),
                's.total_amount as amount',
                DB::raw("'completed' as status"),
            ])
            ->where('s.user_id', $id);

        $aiChatHistory = AiChatSession::with([

            'astrologer:id,name,image',

            'expertise:id,name',

            'messages' => function ($q) {

                $q->select(
                        'id',
                        'session_id',
                        'sender',
                        'message',
                        'charged_amount',
                        'is_free',
                        'created_at'
                    )
                    ->orderByDesc('id');

            }

        ])
        ->where('user_id', $id)
        ->latest('last_message_at')
        ->get();

        /* ================= CALL HISTORY ================= */

        $callHistory = DB::table('call_sessions as cls')
            ->join('users as a', 'a.id', '=', 'cls.astrologer_id')
            ->where('cls.user_id', $id)
            ->select([
                DB::raw("'CALL' as type"),
                'a.code as astrologer_code',
                'a.name as astrologer_name',
                'cls.started_at',
                'cls.ended_at',
                'cls.duration',
                'cls.amount',
                'cls.status',
            ]);

        /* ================= MERGE HISTORY ================= */

        $interactionHistory = $chatHistory
            ->unionAll($callHistory)
            ->orderByDesc('started_at')
            ->get();

        /* ================= LAST 10 AI TRANSACTIONS ================= */

        $aiTransactions = DB::table('ai_chat_transactions as t')
            ->join('ai_chat_sessions as s', 's.id', '=', 't.session_id')
            ->join('ai_astrologers as a', 'a.id', '=', 's.astrologer_id')
            ->join('ai_astrologer_expertises as e', 'e.id', '=', 's.expertise_id')
            ->where('t.user_id', $id)
            ->select(
                't.*',
                'a.name as astrologer_name',
                'e.name as expertise_name'
            )
            ->latest()
            ->take(10)
            ->get();

        /* ================= LAST 3 QUESTIONS ================= */

        $lastQuestions = DB::table('ai_chat_messages as m')
            ->join('ai_chat_sessions as s', 's.id', '=', 'm.session_id')
            ->where('s.user_id', $id)
            ->where('m.sender', 'user')
            ->latest('m.id')
            ->take(3)
            ->get();

        /* ================= LAST 3 ANSWERS ================= */

        $lastAnswers = DB::table('ai_chat_messages as m')
            ->join('ai_chat_sessions as s', 's.id', '=', 'm.session_id')
            ->where('s.user_id', $id)
            ->where('m.sender', 'assistant')
            ->latest('m.id')
            ->take(3)
            ->get();

        /* ================= RECHARGE HISTORY ================= */

        $rechargeHistory = DB::table('wallet_recharges')
            ->where('wallet_id', optional($user->wallet)->id)
            ->orderByDesc('recharged_at')
            ->get();

        /* ================= PROFILE IMAGE ================= */

        $user->profile_image_url = $user->profile_image
            ? asset("storage/user/{$user->profile_image}")
            : asset('default-user.png');

        /* ================= LATEST REVIEWS ================= */

        $latest_reviews = Review::where('user_id', $id)
            ->with('astrologer:id,name,code')
            ->latest()
            ->take(10)
            ->get();

        /* ================= CHAT / AI ASTROLOGER REVIEWS ================= */

        $chatReviewQuery = AstrologerReview::query()
            ->where('user_id', $id)
            ->where('is_active', true);

        $chatReviewSummary = [
            'total_reviews' => (clone $chatReviewQuery)->count(),

            'average_rating' => round(
                (float) ((clone $chatReviewQuery)->avg('rating') ?? 0),
                1
            ),
        ];

        $latest_chat_reviews = (clone $chatReviewQuery)
            ->with('astrologer:id,name,slug,image')
            ->latest()
            ->take(10)
            ->get();

        return view('admin.users.view', compact(
            'user',
            'aiUsage',
            'callSummary',
            'aiChatSummary',
            'totalQuestions',
            'totalReplies',
            'lastChat',
            'interactionHistory',
            'aiTransactions',
            'lastQuestions',
            'lastAnswers',
            'aiChatHistory',
            'rechargeHistory',
            'latest_reviews',
            'chatReviewSummary',
            'latest_chat_reviews'
        ));
    }

    public function getWallet($id)
    {
        $wallet = Wallet::where("user_id", $id)->first();
        $tx = WalletTransaction::where("wallet_id", $wallet->id)->orderByDesc("id")->get();

        return response()->json([
            "wallet" => $wallet,
            "transactions" => $tx
        ]);
    }

    public function postWalletUpdate(Request $request)
    {
        $validator = \Validator::make($request->all(), [
            "user_id" => "required|exists:users,id",
            "type"    => "required|in:credit,debit",
            "amount"  => "required|numeric|min:1",
            "description" => "nullable|string|max:500"
        ]);

        if ($validator->fails()) {
            return response()->json(["message" => $validator->errors()->first()], 422);
        }

        $wallet = Wallet::where("user_id", $request->user_id)->firstOrFail();

        $before = $wallet->balance;

        if ($request->type === "credit") {

            // Increase balance
            $after = $before + $request->amount;

            // Store ONLY the last recharge amount
            $wallet->last_recharge_amount = $request->amount;
            $wallet->last_recharge_at = now();
        }
        else {

            if ($before < $request->amount) {
                return response()->json(["message" => "Insufficient balance"], 422);
            }

            // Decrease balance
            $after = $before - $request->amount;

            // DO NOT change last_recharge_amount here
        }

        $wallet->balance = $after;
        $wallet->save();

        WalletTransaction::create([
            "wallet_id"   => $wallet->id,
            "type"        => $request->type,
            "amount"      => $request->amount,
            "balance_before" => $before,
            "balance_after"  => $after,
            "description" => $request->description,
        ]);

        return response()->json(["message" => "Wallet updated successfully"]);
    }

    public function getReviews($id)
    {
        $reviews = Review::with("astrologer:id,name")
            ->where("user_id", $id)
            ->orderByDesc("id")
            ->get();

        return response()->json(["reviews" => $reviews]);
    }

    private function calculateRating($astrologerId)
    {
        $reviews = Review::where("astrologer_id", $astrologerId)->get();

        $count = $reviews->count();
        $avg   = $count ? round($reviews->avg("rating"), 2) : 0;

        User::where("id", $astrologerId)->update([
            "rating"       => $avg,
            "rating_count" => $count
        ]);
    }

    public function export(Request $request)
    {
        $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date'   => ['nullable', 'date', 'after_or_equal:from_date'],
            'user_id'   => ['nullable', 'exists:users,id'],
            'status'    => ['nullable', 'in:0,1'],
        ]);

        $fromDate = $request->from_date;
        $toDate   = $request->to_date;
        $userId   = $request->user_id;
        $status   = $request->status;

        $fileName = 'users';

        if ($fromDate && $toDate) {
            $fileName .= "_{$fromDate}_to_{$toDate}";
        } elseif ($fromDate) {
            $fileName .= "_from_{$fromDate}";
        } elseif ($toDate) {
            $fileName .= "_up_to_{$toDate}";
        }

        $fileName .= '.xlsx';

        return Excel::download(
            new UsersExport(
                $fromDate,
                $toDate,
                $userId,
                $status
            ),
            $fileName
        );
    }
}
