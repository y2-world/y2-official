<?php

namespace App\Providers\Filament;

use App\Filament\Resources\DbSetlistResource\Pages\CreateDbSetlist;
use App\Filament\Resources\DbSetlistResource\Pages\EditDbSetlist;
use App\Filament\Resources\DbSongResource\Pages\ManageArtistSongs;
use App\Filament\Resources\SlSetlistResource\Pages\CreateSlSetlist;
use App\Filament\Resources\SlSetlistResource\Pages\EditSlSetlist;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Assets\Js;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentAsset;
use Filament\View\PanelsRenderHook;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        // CloudflareがこのJSファイルを長時間（cache-control: max-age=14400）CDNキャッシュするため、
        // URLにクエリを付けずデプロイすると更新後も古い内容が配信され続ける。
        // ファイル更新時刻をクエリに付け、デプロイのたびにURL自体を変えてキャッシュを回避する。
        $draftAutosavePath = public_path('js/filament/draft-autosave.js');
        $draftAutosaveVersion = file_exists($draftAutosavePath) ? filemtime($draftAutosavePath) : time();

        FilamentAsset::register([
            Js::make('draft-autosave', asset('js/filament/draft-autosave.js') . '?v=' . $draftAutosaveVersion),
        ]);

        return $panel
            ->id('admin')
            ->path('admin')
            ->login(\App\Filament\Pages\Auth\Login::class)
            ->brandName('Yuki Official')
            ->colors([
                'primary' => Color::Amber,
            ])
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (): string => view('filament.hooks.draft-autosave')->render(),
                scopes: [
                    CreateSlSetlist::class,
                    EditSlSetlist::class,
                    CreateDbSetlist::class,
                    EditDbSetlist::class,
                ],
            )
            // 会場の別名の一覧の上のタブ（別名 / 類似会場名 / 未使用 / 統合済み）。ほかの一覧のタブと同じくまん中に出す
            ->renderHook(
                PanelsRenderHook::PAGE_HEADER_WIDGETS_BEFORE,
                function (): string {
                    $page = \Livewire\Livewire::current();

                    return view('filament.venue-aliases.tabs', ['active' => $page::VENUE_TAB, 'search' => $page->tableSearch ?? null])->render();
                },
                scopes: [
                    \App\Filament\Resources\VenueAliasResource\Pages\ListVenueAliases::class,
                    \App\Filament\Resources\VenueAliasResource\Pages\VenueNotices::class,
                    \App\Filament\Resources\VenueAliasResource\Pages\VenueUnused::class,
                    \App\Filament\Resources\VenueAliasResource\Pages\VenueUnified::class,
                ],
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('filament.hooks.reorder-handle-only')->render(),
                scopes: [ManageArtistSongs::class],
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('filament.hooks.draft-autosave-clear')->render(),
            )
            // セットリストの入力で、本編とアンコールの間で曲をドラッグで移す（MovesSetlistSongs）
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('filament.hooks.setlist-song-drag')->render(),
            )
            // 日付の欄を、押すとカレンダーが出て数字でも打てるようにする（DbConcertResource の dateInput）
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('filament.hooks.typed-date-picker')->render(),
            )
            // 複数選択の入力欄は幅をプレースホルダーの文字数×半角1文字分にするため、日本語だと途中で切れる。
            // プレースホルダーが出ている間は欄の幅いっぱいにする
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => '<style>
                    .choices__inner .choices__input--cloned:placeholder-shown{min-width:100%!important}
                    .db-reflected .fi-link-icon,.db-reflected svg{color:rgb(22 163 74)!important}
                    .venue-line{height:1.75rem;line-height:1.75rem}
                    tr.venue-row > td{vertical-align:middle}
                    /* 会場の一覧：サイトで表示・編集・削除は右端に寄せ、隠したボタンだけの空の欄は出さない */
                    tr.venue-row > td:has(.venue-buttons){width:1%;white-space:nowrap}
                    table:has(tr.venue-row) .fi-ta-actions-header-cell, tr.venue-row > td.fi-ta-actions-cell{display:none}
                    @media(max-width:640px){
                        .setlist-input-frame .p-6{padding:1rem!important}
                        .setlist-input-tabs{width:100%;min-width:0}
                        .setlist-input-tabs .fi-tabs{max-width:100%;overflow-x:auto;flex-wrap:nowrap}
                        .setlist-encore-groups .fi-fo-repeater-item-header{padding:.5rem .75rem!important;gap:.5rem!important}
                        .setlist-encore-groups .fi-fo-repeater-item-content{padding:.5rem!important}
                        .setlist-encore-groups .setlist-encore-songs .fi-fo-repeater-item-header{padding:.375rem .5rem!important}
                        .setlist-encore-groups .setlist-encore-songs .fi-fo-repeater-item-content{padding:.375rem!important}
                        .setlist-encore-groups .fi-fo-field-wrp{min-width:0}
                    }
                </style>',
            )
            // メニューの並び。アーティスト・外部ユーザーは Yuki's Setlists と Database の両方で使うので General
            ->navigationGroups(['General', "Yuki's Setlists", 'Database', 'Official', 'Admin'])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                \App\Filament\Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
                Widgets\FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                \App\Http\Middleware\AdminLoginForYuki::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
