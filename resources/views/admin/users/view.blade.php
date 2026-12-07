@php
    $dateTime = fn ($value) => $value ? \Carbon\Carbon::parse($value)->format('d M Y, h:i A') : '—';
    $money = fn ($amount) => '₹ ' . number_format($amount ?? 0, 2);
    $wallet = $user->wallet;
    [$activityLabel, $activityColor] = match ($aiUsage['activity']) {
        'paid' => ['Paid questions asked', 'bg-success'],
        'free_only' => ['Free only', 'bg-info text-dark'],
        default => ['No questions yet', 'bg-secondary'],
    };
    $profileFields = [
        'Email' => $user->email,
        'Mobile' => $user->mobile ? trim($user->country_code . ' ' . $user->mobile) : null,
        'Gender' => $user->gender ? ucfirst($user->gender) : null,
        'Date of Birth' => $user->dob?->format('d M Y'),
        'Birth Time' => $user->birth_time ? \Carbon\Carbon::parse($user->birth_time)->format('h:i A') : null,
        'Birth Place' => $user->birth_place['place'] ?? null,
        'Marital Status' => $user->marital_status,
        'Occupation' => $user->occupation,
        'Pincode' => $user->pincode,
        'Address' => $user->address,
        'Joined On' => $dateTime($user->created_at),
        'Last Seen' => $user->last_seen_at?->diffForHumans() ?? 'Never',
    ];
@endphp

<div class="modal-header">
    <h5 class="modal-title">User Details</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>

<div class="modal-body">
    <div class="card border bg-light mb-3">
        <div class="card-body d-flex align-items-center gap-3">
            <img src="{{ $user->profile_image_url }}" alt="" width="64" height="64"
                class="rounded-circle border flex-shrink-0" style="object-fit: cover;">
            <div class="text-break">
                <h5 class="mb-1">{{ $user->name }}</h5>
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <span class="text-muted">{{ $user->code ?: '—' }}</span>
                    <span class="badge {{ $user->status ? 'bg-success' : 'bg-secondary' }}">
                        {{ $user->status ? 'Active' : 'Inactive' }}
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="row row-cols-2 row-cols-lg-4 g-2 mb-3">
        <div class="col">
            <div class="border rounded h-100 p-3">
                <div class="text-muted small mb-1"><i class="bx bx-layer me-1" aria-hidden="true"></i>AI Chat Activity</div>
                <span class="badge rounded-pill fs-6 text-wrap lh-sm px-2 py-1 {{ $activityColor }}">
                    {{ $activityLabel }}
                </span>
            </div>
        </div>
        <div class="col">
            <div class="border rounded h-100 p-3">
                <div class="text-muted small mb-1"><i class="bx bx-message-square-detail me-1" aria-hidden="true"></i>Free Questions Asked</div>
                <div class="fw-semibold">
                    @if ($aiUsage['free_used'] > 0)
                        <i class="bx bx-check-circle text-success" aria-hidden="true"></i> {{ $aiUsage['free_used'] }} asked
                    @else
                        None asked
                    @endif
                </div>
                <div class="small text-muted">Current free limit {{ $aiUsage['free_limit'] }}</div>
            </div>
        </div>
        <div class="col">
            <div class="border rounded h-100 p-3">
                <div class="text-muted small mb-1"><i class="bx bx-time-five me-1" aria-hidden="true"></i>Paid Questions Asked</div>
                <div class="fw-semibold">
                    @if ($aiUsage['paid_questions'] > 0)
                        <i class="bx bx-check-circle text-success" aria-hidden="true"></i> {{ $aiUsage['paid_questions'] }} asked
                    @else
                        None asked
                    @endif
                </div>
            </div>
        </div>
        <div class="col">
            <div class="border rounded h-100 p-3">
                <div class="text-muted small mb-1"><i class="bx bx-wallet me-1" aria-hidden="true"></i>Wallet Balance</div>
                <div class="fw-semibold">{{ $aiUsage['wallet_balance'] === null ? '—' : $money($aiUsage['wallet_balance']) }}</div>
            </div>
        </div>
    </div>

    <ul class="nav nav-pills flex-wrap gap-1 mb-3" role="tablist" aria-label="User details sections">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="user-overview-tab" data-bs-toggle="tab" data-bs-target="#user-overview"
                type="button" role="tab" aria-controls="user-overview" aria-selected="true">Overview</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="user-ai-chats-tab" data-bs-toggle="tab" data-bs-target="#user-ai-chats"
                type="button" role="tab" aria-controls="user-ai-chats" aria-selected="false">AI Chats</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="user-payments-tab" data-bs-toggle="tab" data-bs-target="#user-payments"
                type="button" role="tab" aria-controls="user-payments" aria-selected="false">Payments</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="user-reviews-tab" data-bs-toggle="tab" data-bs-target="#user-reviews"
                type="button" role="tab" aria-controls="user-reviews" aria-selected="false">Reviews</button>
        </li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane show active" id="user-overview" role="tabpanel" aria-labelledby="user-overview-tab">
            <div class="row g-3">
                <div class="col-lg-7">
                    <section class="card border h-100 mb-0">
                        <div class="card-header bg-transparent">
                            <h6 class="card-title mb-0">Basic Information</h6>
                        </div>
                        <div class="card-body">
                            <dl class="row row-cols-1 row-cols-sm-2 row-cols-xl-3 g-3 mb-0">
                                @foreach ($profileFields as $label => $value)
                                    <div class="col">
                                        <dt class="small text-muted fw-normal">{{ $label }}</dt>
                                        <dd class="mb-0 text-break">{{ $value ?? '—' }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </div>
                    </section>
                </div>
                <div class="col-lg-5">
                    <section class="card border h-100 mb-0">
                        <div class="card-header bg-transparent">
                            <h6 class="card-title mb-0">AI Chat Summary</h6>
                        </div>
                        <div class="card-body">
                            <dl class="row row-cols-2 g-3 mb-0">
                                <div class="col">
                                    <dt class="small text-muted fw-normal">Total Sessions</dt>
                                    <dd class="mb-0 fw-semibold">{{ $aiChatSummary->total_sessions }}</dd>
                                </div>
                                <div class="col">
                                    <dt class="small text-muted fw-normal">Total AI Replies</dt>
                                    <dd class="mb-0 fw-semibold">{{ $totalReplies }}</dd>
                                </div>
                                <div class="col">
                                    <dt class="small text-muted fw-normal">AI Chat Spent</dt>
                                    <dd class="mb-0 fw-semibold">{{ $money($aiChatSummary->total_amount) }}</dd>
                                </div>
                                <div class="col">
                                    <dt class="small text-muted fw-normal">Last AI Chat</dt>
                                    <dd class="mb-0">{{ $dateTime($lastChat) }}</dd>
                                </div>
                            </dl>
                        </div>
                    </section>
                </div>
            </div>
        </div>

        <div class="tab-pane" id="user-ai-chats" role="tabpanel" aria-labelledby="user-ai-chats-tab">
            <h6 class="mb-3">AI Chat Sessions</h6>

            @forelse ($aiChatHistory as $chat)
                @php
                    $conversation = [];
                    $userQuestion = null;

                    foreach ($chat->messages->sortBy('id') as $message) {
                        if ($message->sender === 'user') {
                            $userQuestion = $message;
                        } elseif ($message->sender === 'assistant' && $userQuestion) {
                            $conversation[] = ['question' => $userQuestion, 'answer' => $message];
                            $userQuestion = null;
                        }
                    }
                @endphp

                <article class="card border mb-3">
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-2 mb-3">
                            <img src="{{ $chat->astrologer?->imageUrl() ?? asset('default-user.png') }}"
                                alt="" class="rounded-circle border flex-shrink-0" width="44" height="44" style="object-fit: cover;">
                            <div class="text-break">
                                <h6 class="mb-0">{{ $chat->astrologer?->name ?? '—' }}</h6>
                                <div class="text-muted small">{{ $chat->expertise?->name ?? '—' }}</div>
                            </div>
                        </div>

                        <dl class="row row-cols-2 row-cols-lg-4 g-2 mb-0">
                            <div class="col">
                                <dt class="small text-muted fw-normal">Started</dt>
                                <dd class="mb-0">{{ $dateTime($chat->started_at) }}</dd>
                            </div>
                            <div class="col">
                                <dt class="small text-muted fw-normal">Last Message</dt>
                                <dd class="mb-0">{{ $dateTime($chat->last_message_at) }}</dd>
                            </div>
                            <div class="col">
                                <dt class="small text-muted fw-normal">Free Questions Used</dt>
                                <dd class="mb-0">{{ $chat->free_messages_used }}</dd>
                            </div>
                            <div class="col">
                                <dt class="small text-muted fw-normal">Total Amount</dt>
                                <dd class="mb-0 fw-semibold">{{ $money($chat->total_amount) }}</dd>
                            </div>
                        </dl>

                        <details class="border-top mt-3 pt-3">
                            <summary class="text-primary fw-semibold">Last 3 Questions &amp; Answers</summary>
                            <div class="vstack gap-2 mt-3">
                                @forelse (array_slice($conversation, -3) as $chatItem)
                                    <div class="border rounded p-3">
                                        <div class="mb-3">
                                            <div class="fw-semibold small text-primary mb-1">User</div>
                                            <div style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $chatItem['question']->message }}</div>
                                        </div>
                                        <div>
                                            <div class="fw-semibold small text-success mb-1">AI Astrologer</div>
                                            <div style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $chatItem['answer']->message }}</div>
                                        </div>
                                    </div>
                                @empty
                                    <p class="mb-0 text-muted">No conversation found.</p>
                                @endforelse
                            </div>
                        </details>
                    </div>
                </article>
            @empty
                <p class="border rounded text-muted mb-0 p-3">No AI chat sessions found.</p>
            @endforelse
        </div>

        <div class="tab-pane" id="user-payments" role="tabpanel" aria-labelledby="user-payments-tab">
            <section class="card border mb-3">
                <div class="card-header bg-transparent">
                    <h6 class="card-title mb-0">Wallet Summary</h6>
                </div>
                <div class="card-body">
                    <dl class="row row-cols-2 row-cols-md-3 row-cols-xl-6 g-3 mb-0">
                        @foreach ([
                            'Total Added' => $money($wallet?->total_added),
                            'Total Spent' => $money($wallet?->total_spent),
                            'Call Spent' => $money($callSummary->total_amount),
                            'AI Chat Spent' => $money($aiChatSummary->total_amount),
                            'Last Recharge' => $wallet?->last_recharge_at ? $money($wallet->last_recharge_amount) : '—',
                            'Wallet Created' => $wallet?->created_at?->format('d M Y') ?? '—',
                        ] as $label => $value)
                            <div class="col">
                                <dt class="small text-muted fw-normal">{{ $label }}</dt>
                                <dd class="mb-0 fw-semibold">{{ $value }}</dd>
                                @if ($label === 'Last Recharge' && $wallet?->last_recharge_at)
                                    <dd class="mb-0 small text-muted">{{ $dateTime($wallet->last_recharge_at) }}</dd>
                                @endif
                            </div>
                        @endforeach
                    </dl>
                </div>
            </section>

            <section class="card border mb-3">
                <div class="card-header bg-transparent">
                    <h6 class="card-title mb-0">Recharge History</h6>
                </div>
                <div class="table-responsive" style="max-height: 24rem;">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th scope="col">Recharge Time</th>
                                <th scope="col" class="text-end">Amount</th>
                                <th scope="col" class="text-end">Balance Before</th>
                                <th scope="col" class="text-end">Balance After</th>
                                <th scope="col">Payment Method</th>
                                <th scope="col">Gateway Txn</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rechargeHistory as $recharge)
                                <tr>
                                    <td class="text-nowrap">{{ $dateTime($recharge->recharged_at) }}</td>
                                    <td class="text-end text-nowrap fw-semibold">{{ $money($recharge->amount) }}</td>
                                    <td class="text-end text-nowrap">{{ $money($recharge->balance_before) }}</td>
                                    <td class="text-end text-nowrap">{{ $money($recharge->balance_after) }}</td>
                                    <td>{{ strtoupper($recharge->payment_method ?? 'N/A') }}</td>
                                    <td class="text-break">{{ $recharge->gateway_txn_id ?: '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-3">No recharge history found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="card border mb-0">
                <div class="card-header bg-transparent">
                    <h6 class="card-title mb-0">AI Chat Transactions</h6>
                </div>
                <div class="table-responsive" style="max-height: 24rem;">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th scope="col">Date</th>
                                <th scope="col">AI Astrologer</th>
                                <th scope="col">Expertise</th>
                                <th scope="col">Type</th>
                                <th scope="col" class="text-end">Amount</th>
                                <th scope="col" class="text-end">Wallet Before</th>
                                <th scope="col" class="text-end">Wallet After</th>
                                <th scope="col">Remark</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($aiTransactions as $tx)
                                <tr>
                                    <td class="text-nowrap">{{ $dateTime($tx->created_at) }}</td>
                                    <td class="fw-semibold">{{ $tx->astrologer_name }}</td>
                                    <td>{{ $tx->expertise_name }}</td>
                                    <td>
                                        <span class="badge {{ $tx->type === 'debit' ? 'bg-danger' : 'bg-success' }}">
                                            {{ $tx->type === 'debit' ? 'Debit' : 'Credit' }}
                                        </span>
                                    </td>
                                    <td class="text-end text-nowrap">{{ $money($tx->amount) }}</td>
                                    <td class="text-end text-nowrap">{{ $money($tx->balance_before) }}</td>
                                    <td class="text-end text-nowrap">{{ $money($tx->balance_after) }}</td>
                                    <td>{{ $tx->remark ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted py-3">No AI chat transactions found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="tab-pane" id="user-reviews" role="tabpanel" aria-labelledby="user-reviews-tab">
            <div class="row g-3">
                <div class="col-lg-4">
                    <section class="card border mb-0">
                        <div class="card-header bg-transparent">
                            <h6 class="card-title mb-0">Chat Review Summary</h6>
                        </div>
                        <div class="card-body">
                            <dl class="row row-cols-2 g-2 mb-0">
                                <div class="col">
                                    <dt class="small text-muted fw-normal">Total Chat Reviews</dt>
                                    <dd class="mb-0 fw-semibold">{{ $chatReviewSummary['total_reviews'] }}</dd>
                                </div>
                                <div class="col">
                                    <dt class="small text-muted fw-normal">Average Chat Rating</dt>
                                    <dd class="mb-0 fw-semibold">
                                        <i class="bx bxs-star text-warning" aria-hidden="true"></i>
                                        {{ number_format($chatReviewSummary['average_rating'], 1) }} / 5
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </section>
                </div>
                <div class="col-lg-8">
                    <section class="card border mb-0">
                        <div class="card-header bg-transparent">
                            <h6 class="card-title mb-0">Latest Chat Reviews</h6>
                        </div>
                        <div class="list-group list-group-flush">
                            @forelse ($latest_chat_reviews as $review)
                                <article class="list-group-item">
                                    <div class="d-flex flex-wrap justify-content-between gap-2">
                                        <div class="text-break">
                                            <span class="fw-semibold">{{ $review->astrologer?->name ?? '—' }}</span>
                                            @if ($review->astrologer?->slug)
                                                <span class="text-muted small">({{ $review->astrologer->slug }})</span>
                                            @endif
                                        </div>
                                        <span class="small">
                                            <i class="bx bxs-star text-warning" aria-hidden="true"></i>
                                            {{ $review->rating }} / 5
                                        </span>
                                    </div>
                                    <p class="text-break my-2">{{ $review->review ?: 'No review comment.' }}</p>
                                    <div class="text-muted small">{{ $dateTime($review->created_at) }}</div>
                                </article>
                            @empty
                                <p class="text-muted mb-0 p-3">No chat reviews found.</p>
                            @endforelse
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal-footer">
    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
</div>
