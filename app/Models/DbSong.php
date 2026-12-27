<?php

namespace App\Models;

use App\Support\SongTitleNormalizer;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class DbSong extends Model
{
    // 一覧の find(id) を索引で引く（ライブのページを速くするため。中身は DbSongCollection）
    public function newCollection(array $models = []): Collections\DbSongCollection
    {
        return new Collections\DbSongCollection($models);
    }

    protected $table = 'db_songs';

    protected $fillable = [
        'title',
        // 曲のアーティスト表記（「あなたと」の「絢香 × コブクロ」など）。セットリストでは「曲名 / アーティスト」と出す
        'credit',
        'artist_id',
        'text',
        'sort_order',
        'album_id',
        'single_id',
        // 別に数える表記（SeparateTitles）。セトリの別表記のうち、スタンプ帳・Analyze で別の曲のように数えるもの
        'separate_titles',
    ];

    protected $casts = [
        'separate_titles' => 'array',
    ];

    // セットリスト・Summary で「曲名 / アーティスト」と出すアーティスト（行が「アーティスト表記あり」のときだけ使われる）
    public function setlistCredit(): ?string
    {
        $credit = trim((string) $this->credit);

        return $credit === '' ? null : $credit;
    }

    protected static function booted()
    {
        // sort_orderを指定せずに作成された場合、NULLのままだと曲詳細ページのprevious/next取得
        // （where('sort_order', '<', ...)）がIlluminateのIllegal operator and value combination
        // 例外を起こすため、同一アーティスト内の最大値+1を自動的に割り当てる。
        static::creating(function (DbSong $song) {
            if ($song->sort_order === null && $song->artist_id) {
                $song->sort_order = (static::where('artist_id', $song->artist_id)->max('sort_order') ?? -1) + 1;
            }
        });

        // 作成・更新のたびに、同一アーティストでタイトルが一致する未紐付けのSlSongが1件だけ
        // 見つかれば自動で紐付ける（SlSong::booted()の逆方向。どちらを先に登録・編集しても紐付く）。
        // savedを使うのは、createdの時点ではまだ$song->idが確定していない場合があるため、
        // 保存完了後（更新時のタイトル変更でも再チェックされる）に実行する。
        static::saved(function (DbSong $song) {
            if (!$song->artist_id || !$song->title) {
                return;
            }

            $normalizedTitle = SongTitleNormalizer::normalize($song->title);
            $candidates = SlSong::where('artist_id', $song->artist_id)
                ->whereNull('db_song_id')
                ->get(['id', 'title']);
            $matches = $candidates->filter(
                fn(SlSong $candidate) => SongTitleNormalizer::normalize($candidate->title) === $normalizedTitle
            );

            if ($matches->count() === 1) {
                $matches->first()->update(['db_song_id' => $song->id]);
                return;
            }

            if (app()->runningInConsole()) {
                return;
            }

            // 候補が2件以上で自動では決められない場合、サイレントにスキップすると
            // 気づかれないまま未紐付けが放置されるため、管理画面上に通知する。
            // モデルイベントはArtisanコマンド等（通知先のUIが無い文脈）からも発火するため、
            // Web/Livewireリクエスト内でのみ送信する。
            if ($matches->count() > 1) {
                Notification::make()
                    ->warning()
                    ->title('セットリスト楽曲の自動紐付けが曖昧です')
                    ->body("「{$song->title}」に一致する未紐付けのセットリスト楽曲が複数見つかったため、自動紐付けをスキップしました。手動で紐付けてください。")
                    ->persistent()
                    ->send();
                return;
            }

            // 候補が0件でも、「タイトルは一致するが既に別のDbSongに奪われている」SlSongが
            // 存在する場合は、新曲でSlSongがまだ存在しないだけの通常ケースとは違い、
            // データの取り合いが起きている異常な状態なので気づけるようにする。
            $stolenByOther = SlSong::where('artist_id', $song->artist_id)
                ->whereNotNull('db_song_id')
                ->where('db_song_id', '!=', $song->id)
                ->get(['id', 'title', 'db_song_id'])
                ->first(fn(SlSong $candidate) => SongTitleNormalizer::normalize($candidate->title) === $normalizedTitle);

            if ($stolenByOther) {
                $owner = DbSong::find($stolenByOther->db_song_id);
                Notification::make()
                    ->warning()
                    ->title('セットリスト楽曲が既に別の楽曲に紐付いています')
                    ->body("「{$song->title}」に一致するセットリスト楽曲「{$stolenByOther->title}」は既に別の楽曲「"
                        . ($owner?->title ?? '(id: ' . $stolenByOther->db_song_id . ')')
                        . '」に紐付いているため、自動紐付けできませんでした。')
                    ->persistent()
                    ->send();
            }
        });
    }

    // 管理画面（AdminData）で、マイページの UserSong と同じ書き方で絞り込むためのスコープ
    public function scopeOfArtists($query, array $artistIds)
    {
        return $query->whereIn('artist_id', $artistIds);
    }

    public function artist()
    {
        return $this->belongsTo(Artist::class);
    }

    public function slSongs()
    {
        return $this->hasMany(SlSong::class);
    }

    public function getAlbumFromTracklistAttribute()
    {
        // 管理画面で収録アルバムが手動指定されていれば最優先する（同じ曲がリミックス盤等の
        // 別アルバムにも収録されていて、日付順の自動判定だけでは正しい初出を選べない場合の
        // 上書き手段。手動指定が無ければ日付が最も早いものにフォールバックする）
        if ($this->album_id) {
            $manual = DbAlbum::find($this->album_id);
            if ($manual) {
                return $manual;
            }
        }

        $songId = $this->id;
        $contains = fn($album) => collect($album->tracklist ?? [])->pluck('id')->contains((string) $songId);

        // 初出のオリジナルアルバム（ベスト盤・企画盤ではないもの）を基準にする。オリジナルアルバムに入っていない曲だけ、ベスト盤・企画盤のいちばん早いもの
        $albums = DbAlbum::where('artist_id', $this->artist_id)
            ->orderBy('date', 'asc')
            ->get();

        return $albums->where('best', 0)->where('special', 0)->first($contains) ?? $albums->first($contains);
    }

    public function getSingleFromTracklistAttribute()
    {
        // 収録アルバムと同様、手動指定があれば最優先する
        if ($this->single_id) {
            $manual = DbSingle::find($this->single_id);
            if ($manual) {
                return $manual;
            }
        }

        $songId = $this->id;
        // カップリングのライブ音源（「labo (live at …)」）だけが入っているシングルは、その曲のシングルにしない（2026-11-29）
        $contains = fn($single) => collect($single->tracklist ?? [])
            ->contains(fn ($track) => (string) ($track['id'] ?? '') === (string) $songId && !static::isLiveVersion($track['exception'] ?? null));

        return DbSingle::where('artist_id', $this->artist_id)
            ->orderBy('date', 'asc')
            ->get()
            ->first($contains);
    }

    // シングル・アルバムの曲目の表記（exception）がライブ音源か（「(Live at Tokyo Dome)」「年末ライブ「FOR ROOTS」」など）
    public static function isLiveVersion(?string $exception): bool
    {
        return $exception !== null && preg_match('/\blive\b|ライブ/iu', $exception) === 1;
    }

    // この曲（db_songs.id）が実際に演奏されたDbSetlist（setlist/encore列内に自分のidまたは
    // タイトル一致の項目を含むもの）を、演奏日（tour.date1）降順で返す。
    // DbSetController@show の抽出ロジックと同じ考え方（Eloquentリレーションではなく
    // JSON列の総当たりスキャンになるのは、db_setlists側が曲IDを外部キーとして持たないため）。
    public function performedTourSetlists()
    {
        $id = $this->id;
        $title = $this->title;
        $artistId = $this->artist_id;

        // 全部のセットリストを読むと重い（3,000件以上）ので、DB で候補に絞ってから下で今までどおり確かめる。
        // 候補：この曲の id が入っているセットリスト（数字・文字のどちらでも）と、曲名で探す同じアーティストのツアーのセットリスト
        $query = DbSetlist::with('tour');
        if (\Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql') {
            $query->where(function ($q) use ($id, $artistId) {
                foreach (['setlist', 'encore'] as $column) {
                    $q->orWhereRaw("{$column}::jsonb @> ?::jsonb", [json_encode([['song' => (int) $id]])])
                        ->orWhereRaw("{$column}::jsonb @> ?::jsonb", [json_encode([['song' => (string) $id]])]);
                }
                $q->orWhereIn('tour_id', DbConcert::where('artist_id', $artistId)->select('id'));
            });
        }

        return $query->get()
            ->filter(function ($setlistModel) use ($id, $title, $artistId) {
                $lists = array_merge($setlistModel->setlist ?? [], $setlistModel->encore ?? []);

                foreach ($lists as $entry) {
                    if (!isset($entry['song'])) {
                        continue;
                    }
                    if (is_numeric($entry['song']) && (int) $entry['song'] === (int) $id) {
                        return true;
                    }
                    if (!is_numeric($entry['song']) && !static::isTextEntry($entry)) {
                        // 曲名の文字列一致は同名異アーティスト曲を拾ってしまうため、
                        // このセットリストのツアーが自分と同じアーティストのものである場合に限定する
                        if (optional($setlistModel->tour)->artist_id !== $artistId) {
                            continue;
                        }
                        $entryTitle = preg_replace('/\s*\[[^\]]+\]/u', '', $entry['song']);
                        if (trim($entryTitle) === $title) {
                            return true;
                        }
                    }
                }
                return false;
            })
            ->sortByDesc(fn ($setlistModel) => optional($setlistModel->tour)->date1)
            ->values();
    }

    // 楽曲ページへのリンク。曲名と違う表記（アルバム・シングルの収録表記、セトリの別表記）で
    // 出しているリンクは、楽曲ページもその表記で絞り込んだ状態で開く
    public static function showUrl($id, ?string $displayTitle = null): string
    {
        static $titles = [];
        $url = url('/database/songs', $id);
        if ($displayTitle === null || trim($displayTitle) === '') {
            return $url;
        }
        // 1曲ずつ問い合わせず、初めて要るときに全曲の曲名をまとめて読む（ライブのページで30回近く問い合わせていた）
        if (!array_key_exists($id, $titles)) {
            $titles += self::query()->pluck('title', 'id')->all();
            $titles[$id] ??= null;
        }

        return trim($displayTitle) === $titles[$id] ? $url : $url . '?' . http_build_query(['title' => trim($displayTitle)]);
    }

    // セットリストの中でこの曲にあたる項目が、どの表記で載っているか（別表記があればそれ、無ければ曲名）を返す。
    // 楽曲ページの表記ごとの絞り込み（All / 表記1 / 表記2）に使う。$slSongIds を渡すとセットリストサイト側（SlSetlist）の曲IDで照合する
    // 管理画面の「＋」で曲名の文字のまま入れた曲（as_text）。同じ曲名の登録曲があっても、その曲としては数えない
    public static function isTextEntry(array $entry): bool
    {
        return !empty($entry['as_text']) && !is_numeric($entry['song'] ?? null);
    }

    public function performanceTitlesIn(array $entries, array $slSongIds = []): array
    {
        $entries = array_filter($entries, fn ($entry) => !static::isTextEntry((array) $entry));

        return \App\Support\PerformanceTitles::in($entries, function ($song) use ($slSongIds) {
            if (is_numeric($song)) {
                return $slSongIds ? in_array((string) (int) $song, $slSongIds, true) : (int) $song === (int) $this->id;
            }
            return trim(preg_replace('/\s*\[[^\]]+\]/u', '', $song)) === $this->title;
        }, $this->title);
    }

    // 福山雅治のDOUBLE ENCOREは弾き語りなので、このセットリストでこの曲がDOUBLE ENCOREで演奏されたかを返す
    // （楽曲ページで弾き語りアイコンを出すため）。福山雅治以外のアーティストでは常にfalse
    public function isHikigatariIn(DbSetlist $setlist): bool
    {
        if ((int) $this->artist_id !== \App\Support\EncoreBlocks::HIKIGATARI_ARTIST_ID) {
            return false;
        }

        return $this->performanceTitlesIn(\App\Support\EncoreBlocks::doubleEncore($setlist->encore ?? [])) !== [];
    }

    // このセットリストでこの曲をDOUBLE ENCORE以外（本編・1つ目のアンコール）で演奏したか
    // （弾き語りと通常の両方で演奏した公演に、ギターとマイクのアイコンを出すため）
    public function isNormalIn(DbSetlist $setlist): bool
    {
        return $this->performanceTitlesIn(array_merge($setlist->setlist ?? [], \App\Support\EncoreBlocks::withoutDoubleEncore($setlist->encore ?? []))) !== [];
    }

    // この曲が演奏されたDbSetlist（performedTourSetlists()と同じ抽出結果）のうち、
    // ログイン中の外部ユーザー本人が「参加した」と記録しているものに対応するツアーを、
    // 開催日（tour.date1）降順で返す（未ログイン時は空）。
    // $tourSetlists を渡せば同じ抽出結果を再利用でき、渡さなければ自前で計算する。
    // $user：その人の参加記録（渡さなければログイン中の人。ほかの人のプロフィールから来たとき）
    public function myAttendedTours($tourSetlists = null, $user = null)
    {
        $user ??= Auth::guard('external')->user();
        if (!$user) {
            return collect();
        }

        $matchingSetlistIds = ($tourSetlists ?? $this->performedTourSetlists())->pluck('id');

        return $user
            ->attendances()
            ->whereIn('db_setlist_id', $matchingSetlistIds)
            ->with('dbSetlist.tour')
            ->get()
            ->pluck('dbSetlist.tour')
            ->filter()
            ->unique('id')
            ->sortByDesc(fn ($tour) => $tour->date1)
            ->values();
    }

    // 指定ユーザーの参加記録を古い順に見ていったとき、このアーティストの曲の中で各曲が
    // 何番目に初めて登場したかのマップ（[db_song_id => 番号, ...]）を返す。
    // AttendanceController::index の#（曲番）・Previous/Next（初めて聴いた順）と同じ考え方。
    public static function firstSeenOrderFor(\App\Models\ExternalUser $user, int $artistId): array
    {
        $orderedAttendances = $user
            ->attendances()
            ->whereHas('dbSetlist.tour', fn ($q) => $q->ofSongArtist($artistId))
            ->with('dbSetlist')
            ->orderBy('attended_date')
            ->get();

        // 組になっているアーティストのライブも見るので、このアーティストの曲だけ数える
        $ownSongIds = static::where('artist_id', $artistId)->pluck('id')->flip();
        $firstSeenOrder = [];
        foreach ($orderedAttendances as $attendance) {
            $setlist = $attendance->dbSetlist;
            if (!$setlist) {
                continue;
            }
            foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $s) {
                if (isset($s['song']) && is_numeric($s['song']) && isset($ownSongIds[(int) $s['song']])) {
                    $sid = (int) $s['song'];
                    if (!isset($firstSeenOrder[$sid])) {
                        $firstSeenOrder[$sid] = count($firstSeenOrder) + 1;
                    }
                }
            }
        }

        return $firstSeenOrder;
    }

    // この曲（db_songs.id）に紐づくSlSong（複数の可能性あり）を演奏している
    // SlSetlist（セットリストサイト側の全記録＝運営者本人のライブ参加履歴）を、
    // 日付降順で返す。SlSongController@showの抽出ロジックと同じ考え方。
    public function performedSlSetlists()
    {
        $slSongIds = $this->slSongs()->pluck('id')->map(fn ($id) => (string) $id)->all();
        $title = $this->title;

        if (empty($slSongIds)) {
            return collect();
        }

        $expandFes = function ($items) {
            $result = [];
            foreach ($items as $item) {
                if (($item['type'] ?? 'song') === 'block') {
                    foreach ($item['songs'] ?? [] as $s) {
                        $result[] = $s;
                    }
                } else {
                    $result[] = $item;
                }
            }
            return $result;
        };

        return SlSetlist::all()
            ->filter(function ($setlist) use ($slSongIds, $title, $expandFes) {
                $allLists = array_merge(
                    $setlist->setlist ?? [],
                    $setlist->encore ?? [],
                    $expandFes($setlist->fes_setlist ?? []),
                    $expandFes($setlist->fes_encore ?? [])
                );

                foreach ($allLists as $entry) {
                    $song = $entry['song'] ?? null;
                    if ($song === null) {
                        continue;
                    }
                    if (is_numeric($song) && in_array((string) (int) $song, $slSongIds, true)) {
                        return true;
                    }
                    if (!is_numeric($song) && !static::isTextEntry($entry)) {
                        $entryTitle = preg_replace('/\s*\[[^\]]+\]/u', '', $song);
                        if (trim($entryTitle) === $title) {
                            return true;
                        }
                    }
                }
                return false;
            })
            ->sortByDesc('date')
            ->values();
    }
}
