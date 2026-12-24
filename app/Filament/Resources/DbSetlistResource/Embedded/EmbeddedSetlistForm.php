<?php

namespace App\Filament\Resources\DbSetlistResource\Embedded;

// ライブ情報の画面の中に出すセットリストの入力（EmbeddedSetlistEditor・EmbeddedSetlistCreator）。
// アーティスト・ツアーの欄は出さず、基本情報は閉じておく（DbSetlistResource::form）
interface EmbeddedSetlistForm
{
}
