{{-- ベルの一覧の中身（「お知らせはありません」とお知らせ1件ずつ）。My Page を開いたときと、開いたままで取り直すとき（mypage.notices）に使う --}}
    <p class="hub-notice-empty"{{ \App\Support\MyPageNotices::keys($notices) ? ' hidden' : '' }}>お知らせはありません</p>
    @php
        // 並び：コメント・投稿・ライブ・今日の公演は種類をまぜて新しい順（コメント・投稿は書いた日時、ライブは登録した日時、今日の公演はその日の9時）。都道府県が未設定の会場はいちばん下。
        // 1件ずつに分けて、下の @switch はその1件だけを持つ形（['type' => …, 'comments' => [1件]] など）で出す
        $sorted = collect($notices)->flatMap(function ($n) {
            return match ($n['type']) {
                'comments' => collect($n['comments'])->map(fn ($c) => ['type' => 'comments', 'comments' => [$c], 'time' => $c->created_at]),
                'posts' => collect($n['posts'])->map(fn ($p) => ['type' => 'posts', 'posts' => [$p], 'time' => $p->created_at]),
                'today' => collect($n['todays'])->map(fn ($row) => ['type' => 'today', 'todays' => [$row], 'time' => $row['time']]),
                'live' => collect($n['lives'])->map(fn ($row) => ['type' => 'live', 'lives' => [$row], 'time' => $row['time'] ?? null]),
                default => [$n + ['time' => null]],
            };
        })->sortByDesc(fn ($n) => $n['time'] ? $n['time']->getTimestamp() : -1)->values();
    @endphp
    @foreach ($sorted as $notice)
        @switch($notice['type'])
            @case('comments')
                @foreach ($notice['comments'] as $comment)
                    @php $t = $comment->attendance->attendedTour; @endphp
                    <div class="hub-notice-entry{{ \App\Support\MyPageNotices::isRead('comment:' . $comment->id) ? ' is-read' : '' }}" data-key="comment:{{ $comment->id }}">
                        <span class="hub-notice-icon is-comment"><i class="fa-solid fa-comment"></i></span>
                        <a class="hub-notice-main" href="{{ route('mypage.attendances.show', ['attendance' => $comment->attendance, 'tab' => 'comment']) }}">
                            <span class="hub-notice-msg"><b>{{ $comment->externalUser?->name ?: 'ゲスト' }}</b>さんがコメントしました</span>
                            <span class="hub-notice-sub">「{{ \Illuminate\Support\Str::limit($comment->body, 80) }}」</span>
                            <span class="hub-notice-meta">{{ $comment->created_at?->diffForHumans() }} ・ {{ $t?->artist?->name }} {{ $t?->title }}</span>
                        </a>
                        <button type="button" class="hub-notice-dismiss" aria-label="消す"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                @endforeach
                @break
            @case('today')
                @foreach ($notice['todays'] as $row)
                    <div class="hub-notice-entry{{ \App\Support\MyPageNotices::isRead($row['key']) ? ' is-read' : '' }}" data-key="{{ $row['key'] }}">
                        <span class="hub-notice-icon is-today"><i class="fa-solid fa-ticket"></i></span>
                        <a class="hub-notice-main" href="{{ $row['url'] }}">
                            <span class="hub-notice-msg">{{ $row['title'] }}</span>
                            @if ($row['body'] !== '')<span class="hub-notice-sub" style="white-space: pre-line;">{{ $row['body'] }}</span>@endif
                        </a>
                        <button type="button" class="hub-notice-dismiss" aria-label="消す"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                @endforeach
                @break
            @case('posts')
                @foreach ($notice['posts'] as $post)
                    @php $t = $post->attendedTour; @endphp
                    <div class="hub-notice-entry{{ \App\Support\MyPageNotices::isRead('post:' . $post->id) ? ' is-read' : '' }}" data-key="post:{{ $post->id }}">
                        <span class="hub-notice-icon is-post"><i class="fa-solid fa-pen"></i></span>
                        <a class="hub-notice-main" href="{{ route('mypage.attendances.show', ['attendance' => $post, 'from' => 'timeline']) }}">
                            <span class="hub-notice-msg"><b>{{ $post->externalUser?->name ?: 'ゲスト' }}</b>さんが{{ $post->notice_same_show ? '同じ公演に参加しました' : '投稿しました' }}</span>
                            <span class="hub-notice-sub">{{ $t?->artist?->name }} {{ $t?->title }}</span>
                            <span class="hub-notice-meta">{{ $post->created_at?->diffForHumans() }}</span>
                        </a>
                        <button type="button" class="hub-notice-dismiss" aria-label="消す"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                @endforeach
                @break
            @case('live')
                @foreach ($notice['lives'] as $row)
                    @if ($row['first'])
                        <div class="hub-notice-entry{{ \App\Support\MyPageNotices::isRead($row['key']) ? ' is-read' : '' }}" data-key="{{ $row['key'] }}">
                            <span class="hub-notice-icon is-first"><i class="fa-solid fa-seedling"></i></span>
                            <a class="hub-notice-main" href="{{ $row['url'] }}">
                                <span class="hub-notice-msg">初めて生で聴いた曲が <b>{{ $row['first'] }}曲</b> ありました</span>
                                <span class="hub-notice-songs">{{ implode(' / ', $row['songs']) }}</span>
                                <span class="hub-notice-meta">{{ str_replace('-', '.', (string) $row['date']) }} ・ {{ $row['artist'] }} {{ $row['title'] }}</span>
                            </a>
                            <button type="button" class="hub-notice-dismiss" aria-label="消す"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                    @endif
                    @if (!empty($row['welcome']))
                        {{-- Welcome Back（10年以上振りに聴いた曲）も別のお知らせ --}}
                        <div class="hub-notice-entry{{ \App\Support\MyPageNotices::isRead(\App\Support\MyPageNotices::welcomeKey($row['key'])) ? ' is-read' : '' }}" data-key="{{ \App\Support\MyPageNotices::welcomeKey($row['key']) }}">
                            <span class="hub-notice-icon is-welcome"><i class="fa-solid fa-rotate-left"></i></span>
                            <a class="hub-notice-main" href="{{ $row['url'] }}">
                                <span class="hub-notice-msg">{{ \App\Support\MyPageNotices::WELCOME_YEARS }}年以上振りに聴いた曲が <b>{{ count($row['welcome']) }}曲</b> ありました</span>
                                <span class="hub-notice-songs is-welcome">{{ implode(' / ', array_map(fn ($song) => \App\Support\MyPageNotices::welcomeLabel($song), $row['welcome'])) }}</span>
                                <span class="hub-notice-meta">{{ str_replace('-', '.', (string) $row['date']) }} ・ {{ $row['artist'] }} {{ $row['title'] }}</span>
                            </a>
                            <button type="button" class="hub-notice-dismiss" aria-label="消す"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                    @endif
                    @if ($row['completes'])
                        {{-- Complete は First Listens とは別のお知らせ --}}
                        <div class="hub-notice-entry{{ \App\Support\MyPageNotices::isRead(\App\Support\MyPageNotices::completeKey($row['key'])) ? ' is-read' : '' }}" data-key="{{ \App\Support\MyPageNotices::completeKey($row['key']) }}">
                            <span class="hub-notice-icon is-complete"><i class="fa-solid fa-trophy"></i></span>
                            {{-- 押したらそのアーティストのスタンプ帳へ --}}
                            <a class="hub-notice-main" href="{{ $row['completeUrl'] ?? $row['url'] }}">
                                @foreach ($row['completes'] as $complete)
                                    <span class="hub-notice-msg"><b>{{ $complete }}</b> をコンプリートしました</span>
                                @endforeach
                                <span class="hub-notice-meta">{{ str_replace('-', '.', (string) $row['date']) }} ・ {{ $row['artist'] }} {{ $row['title'] }}</span>
                            </a>
                            <button type="button" class="hub-notice-dismiss" aria-label="消す"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                    @endif
                @endforeach
                @break
            @case('venue_prefecture')
                @foreach ($notice['venues'] as $v)
                    <div class="hub-notice-entry" data-key="{{ \App\Support\MyPageNotices::venueKey($v['venue']) }}" data-venue="{{ $v['venue'] }}">
                        <span class="hub-notice-icon is-venue"><i class="fa-solid fa-location-dot"></i></span>
                        <div class="hub-notice-main">
                            <span class="hub-notice-msg">都道府県が未設定の会場があります</span>
                            <span class="hub-notice-venue-row">
                                <span class="hub-notice-sub">{{ $v['venue'] }}</span>
                                <span class="hub-notice-inputs">
                                    <select class="hub-notice-select" aria-label="{{ $v['venue'] }} の都道府県">
                                        <option value="" selected disabled>選択</option>
                                        @foreach (\App\Models\VenuePrefecture::NAMES as $code => $name)
                                            <option value="{{ $code }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                    <input type="text" class="hub-notice-country" placeholder="国" hidden>
                                    <button type="button" class="hub-notice-save" aria-label="保存" hidden><i class="fa-solid fa-check"></i></button>
                                </span>
                            </span>
                        </div>
                        <button type="button" class="hub-notice-dismiss" aria-label="消す"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                @endforeach
                @break
        @endswitch
    @endforeach
