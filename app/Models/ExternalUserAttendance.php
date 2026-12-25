<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExternalUserAttendance extends Model
{
    protected $fillable = [
        'external_user_id',
        'db_setlist_id',
        'user_setlist_id',
        'db_concert_id',
        'user_concert_id',
        'sl_setlist_id',
        'sl_artist_id',
        'sl_label',
        'attended_date',
        'attended_part',
        'venue',
        'selected_daily_songs',
        'rating',
        'cover_image_url',
    ];

    protected $casts = [
        'attended_date' => 'date',
        'selected_daily_songs' => 'array',
    ];

    public function externalUser()
    {
        return $this->belongsTo(ExternalUser::class);
    }

    public function comments()
    {
        return $this->hasMany(TimelineComment::class)->with('externalUser')->orderBy('created_at');
    }

    public function dbSetlist()
    {
        return $this->belongsTo(DbSetlist::class, 'db_setlist_id');
    }

    public function userSetlist()
    {
        return $this->belongsTo(UserSetlist::class, 'user_setlist_id');
    }

    // 参加予定（パターン未選択）の記録が指すツアー・ライブ
    public function dbConcert()
    {
        return $this->belongsTo(DbConcert::class, 'db_concert_id');
    }

    public function userConcert()
    {
        return $this->belongsTo(UserConcert::class, 'user_concert_id');
    }

    // Database にライブが無い公演の投稿（Yuki 本人）：Yuki's Setlists の公演を直接指す。セトリは Yuki's Setlists から出す
    public function slSetlist()
    {
        return $this->belongsTo(SlSetlist::class, 'sl_setlist_id');
    }

    // その公演の出演者（フェスはこの出演者のステージだけを出す）
    public function slArtist()
    {
        return $this->belongsTo(Artist::class, 'sl_artist_id');
    }

    // Yuki's Setlists の公演を指す投稿か（Yuki's Setlists の公演が消えて、つながりが外れたものも）
    public function getIsSlPostAttribute(): bool
    {
        return (bool) $this->sl_artist_id && !$this->db_setlist_id && !$this->user_setlist_id && !$this->db_concert_id && !$this->user_concert_id;
    }

    // 参加予定：まだセットリストパターンを選んでいない記録（統計には数えない・投稿にセトリを載せない）。
    // Yuki's Setlists の公演の投稿は、公演日の前だけ参加予定（公演日からは Yuki's Setlists のセトリをそのまま出す）
    public function getIsPlannedAttribute(): bool
    {
        if ($this->is_sl_post) {
            return $this->attended_date && $this->attended_date->toDateString() > now()->toDateString();
        }

        return !$this->db_setlist_id && !$this->user_setlist_id;
    }

    // 「参加予定」と出すか：セトリ（パターン）を選んでいない記録で、公演日の前日まで（当日からは出さない）。
    // 通知の「同じ公演に参加予定です」も同じ（それ以外は「参加しました」）
    public function getIsUpcomingPlanAttribute(): bool
    {
        return $this->is_planned && (!$this->attended_date || $this->attended_date->toDateString() > now()->toDateString());
    }

    // 参加予定の記録に、セットリストを追加できるか（公演日以降）
    public function getCanAddSetlistAttribute(): bool
    {
        return $this->is_planned && !$this->is_sl_post && $this->attended_date && $this->attended_date->toDateString() <= now()->toDateString();
    }

    // 同じ公演（同じツアーの同じ日）に参加した・参加予定のほかの人の記録（1人1件。参加記録のページの「同じ公演に参加」と同じ決め方）
    public function sameShowOthers()
    {
        $official = $this->is_official;
        $tourId = $this->is_planned
            ? ($this->db_concert_id ?: $this->user_concert_id)
            : ($official ? $this->dbSetlist?->tour_id : $this->userSetlist?->user_concert_id);
        if (!$tourId || !$this->attended_date) {
            return collect();
        }

        return static::with('externalUser')
            ->where('external_user_id', '!=', $this->external_user_id)
            ->whereDate('attended_date', $this->attended_date)
            ->where(fn ($q) => $official
                ? $q->where('db_concert_id', $tourId)->orWhereHas('dbSetlist', fn ($s) => $s->where('tour_id', $tourId))
                : $q->where('user_concert_id', $tourId)->orWhereHas('userSetlist', fn ($s) => $s->where('user_concert_id', $tourId)))
            ->orderBy('id')
            ->get()
            ->unique('external_user_id')
            ->values();
    }

    // 公式のツアー（db_concerts）の記録か。参加予定の記録はパターンが無いので、ツアーの列でも見る。
    // Yuki's Setlists の公演の投稿も、アーティストは公式のアーティストなので公式
    public function getIsOfficialAttribute(): bool
    {
        return (bool) ($this->db_setlist_id || $this->db_concert_id || $this->is_sl_post);
    }

    // 統計など「実際に参加したライブ」だけを数えるところで使う（参加予定を除く）
    public function scopeWithSetlist($query)
    {
        return $query->where(fn ($q) => $q->whereNotNull('db_setlist_id')->orWhereNotNull('user_setlist_id'));
    }

    // db_setlist_id / user_setlist_id のどちらか一方だけが埋まっているため、
    // 呼び出し側が公式/ユーザー登録の別を意識せずに済むよう、実際に紐づく方を返す統一アクセサ。
    // 必ず ->load(['dbSetlist.tour.artist', 'userSetlist.concert.artist']) 済みの状態で呼ぶこと。
    public function getAttendedSetlistAttribute()
    {
        return $this->db_setlist_id ? $this->dbSetlist : $this->userSetlist;
    }

    // DbConcert（tour()経由）とUserConcert（concert()経由）はリレーション名が違うため、
    // どちらの場合でも同じ書き方（$attendance->attendedTour）でツアー・ライブを取得できるようにする。
    public function getAttendedTourAttribute()
    {
        // Yuki's Setlists の公演の投稿は、Database のライブの形（保存しない DbConcert）にして、一覧・タイムラインの表をそのまま使う
        if ($this->is_sl_post) {
            return $this->slTour();
        }
        $setlist = $this->attendedSetlist;
        if (!$setlist) {
            // 参加予定の記録は、ツアー・ライブを直接指している
            return $this->db_concert_id ? $this->dbConcert : ($this->user_concert_id ? $this->userConcert : null);
        }
        return $this->db_setlist_id ? $setlist->tour : $setlist->concert;
    }

    // Yuki's Setlists の公演を、保存しない DbConcert にしたもの（id は無い。名前・種類・アーティスト・日付・会場だけ）
    private $slTourCache = null;

    public function slTour(): ?DbConcert
    {
        if (!$this->is_sl_post) {
            return null;
        }
        if ($this->slTourCache) {
            return $this->slTourCache;
        }
        $setlist = $this->slSetlist;
        $tour = new DbConcert();
        $tour->forceFill([
            'title' => $setlist?->title ?? '',
            // フェスは Database のフェス（type 2）と同じに。単独のライブは単発ライブ（type 1）
            'type' => $setlist?->fes ? 2 : 1,
            'fes' => (bool) $setlist?->fes,
            'artist_id' => $this->sl_artist_id,
            // コーナー名のブロックの投稿は、出演者の名前（stageName）をコーナー名にする
            'guest_of' => $this->sl_label,
            'date1' => $setlist?->date ?? $this->attended_date,
            'venue' => $setlist?->venue ?? $this->venue,
        ]);
        $tour->setRelation('artist', $this->slArtist);

        return $this->slTourCache = $tour;
    }

    // 参加記録から、アーティストごとに初めてライブに行った日（"official-{id}" / "user-{id}" => 'Y-m-d'）。
    // スタンプ帳の並び（初めてライブに行った順）に使う。参加日が無い記録はライブの開始日で代える
    public static function firstDatesByArtistRef($attendances): array
    {
        $dates = [];
        foreach ($attendances as $attendance) {
            $tour = $attendance->attendedTour;
            $artistId = $attendance->is_official ? $tour?->artist_id : $tour?->user_artist_id;
            if (!$artistId) {
                continue;
            }
            $ref = ($attendance->is_official ? 'official-' : 'user-') . $artistId;
            $date = $attendance->attended_date?->format('Y-m-d') ?? substr((string) ($tour->date1 ?? $tour->date ?? ''), 0, 10);
            if ($date !== '' && (!isset($dates[$ref]) || $date < $dates[$ref])) {
                $dates[$ref] = $date;
            }
        }
        return $dates;
    }
}
