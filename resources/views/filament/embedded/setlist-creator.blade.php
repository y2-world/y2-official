{{-- ライブ情報の編集画面の中の、1件目のセットリストの入力（EmbeddedSetlistCreator）。保存はライブ情報の「変更を保存」から --}}
<div>
    {{-- 下書きの自動保存（このライブの1件目のセットリスト） --}}
    <div x-data="draftAutosave({ draftKey: @js(parse_url(\App\Filament\Resources\DbSetlistResource::getUrl('create'), PHP_URL_PATH) . '?tour_id=' . ($this->forNewTour ? 'new' : $this->embeddedTourId)) })"></div>

    {{ $this->form }}

    {{-- ポップアップは、ライブ情報のフォームの中に入れ子にならないよう、ページの一番外（body）へ移す（入れ子だとポップアップやライブ情報の「保存」が効かない） --}}
    @teleport('body')
        <div>
            <x-filament-actions::modals />
        </div>
    @endteleport
</div>
