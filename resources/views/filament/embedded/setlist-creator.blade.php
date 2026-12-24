{{-- ライブ情報の編集画面の中の、1件目のセットリストの入力（EmbeddedSetlistCreator）。保存はライブ情報の「変更を保存」から --}}
<div>
    {{-- 下書きの自動保存（このライブの1件目のセットリスト） --}}
    <div x-data="draftAutosave({ draftKey: @js(parse_url(\App\Filament\Resources\DbSetlistResource::getUrl('create'), PHP_URL_PATH) . '?tour_id=' . $this->embeddedTourId) })"></div>

    {{ $this->form }}

    <x-filament-actions::modals />
</div>
