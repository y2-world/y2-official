{{-- ライブ情報の編集画面の中のセットリストの編集（EmbeddedSetlistEditor）。保存はライブ情報の「変更を保存」から --}}
<div>
    {{-- 下書きの自動保存。パターンの編集画面と同じ下書き（同じキー）にする --}}
    <div x-data="draftAutosave({ draftKey: @js(parse_url(\App\Filament\Resources\DbSetlistResource::getUrl('edit', ['record' => $this->record]), PHP_URL_PATH)) })"></div>

    {{ $this->form }}

    {{-- ポップアップは、ライブ情報のフォームの中に入れ子にならないよう、ページの一番外（body）へ移す（入れ子だとポップアップやライブ情報の「保存」が効かない） --}}
    @teleport('body')
        <div>
            <x-filament-actions::modals />
        </div>
    @endteleport
</div>
