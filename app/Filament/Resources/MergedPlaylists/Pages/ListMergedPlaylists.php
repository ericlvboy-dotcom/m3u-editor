<?php

namespace App\Filament\Resources\MergedPlaylists\Pages;

use App\Filament\Resources\MergedPlaylists\MergedPlaylistResource;
use App\Filament\Support\LivePlaylistOutputFields;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMergedPlaylists extends ListRecords
{
    protected static string $resource = MergedPlaylistResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->slideOver()
                ->mutateDataUsing(fn (array $data): array => LivePlaylistOutputFields::storeSortToggles($data))
                ->successRedirectUrl(fn ($record): string => EditMergedPlaylist::getUrl(['record' => $record])),
        ];
    }
}
