<?php

use App\Facades\PlaylistFacade;
use App\Filament\Resources\MergedPlaylists\Pages\EditMergedPlaylist;
use App\Filament\Resources\MergedPlaylists\Pages\ListMergedPlaylists;
use App\Filament\Resources\MergedPlaylists\RelationManagers\PlaylistsRelationManager;
use App\Models\Channel;
use App\Models\Group;
use App\Models\Playlist;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

it('creates independent merged playlists from the list even when they share a source', function () {
    Bus::fake();
    Http::preventStrayRequests();
    $user = User::factory()->create();
    $this->actingAs($user);
    $source = Playlist::factory()->for($user)->create();
    $extra = Playlist::factory()->for($user)->create();

    foreach ([[$source, 'Sports TV'], [$extra, 'Family TV']] as [$playlist, $title]) {
        $group = Group::factory()->for($user)->for($playlist)->create(['type' => 'live']);
        Channel::factory()->for($user)->for($playlist)->for($group)->create([
            'name' => $title, 'title' => $title, 'enabled' => true, 'is_vod' => false,
        ]);
    }

    foreach (['Family', 'Sports'] as $name) {
        $isFamily = $name === 'Family';
        Livewire::test(ListMergedPlaylists::class)
            ->callAction('create', data: [
                'name' => $name,
                'sort_live_groups_alpha' => $isFamily,
                'sort_live_channels_alpha' => ! $isFamily,
            ])
            ->assertHasNoActionErrors();

        $merged = $user->mergedPlaylists()->where('name', $name)->sole();
        Livewire::test(PlaylistsRelationManager::class, [
            'ownerRecord' => $merged,
            'pageClass' => EditMergedPlaylist::class,
        ])->callTableAction('attach', data: [
            'recordId' => $source->id,
            'include_live' => true,
            'include_vod' => $isFamily,
            'include_series' => $isFamily,
        ])->assertHasNoTableActionErrors();
        if ($isFamily) {
            $merged->playlists()->attach($extra->id);
        }
    }

    [$family, $sports] = $user->mergedPlaylists()->orderBy('id')->get();
    Livewire::test(ListMergedPlaylists::class)->assertCanSeeTableRecords([$family, $sports]);

    expect($family->live_group_sort)->toBe('az')
        ->and($family->live_channel_sort)->toBe('default')
        ->and($sports->live_group_sort)->toBe('default')
        ->and($sports->live_channel_sort)->toBe('az')
        ->and($family->sourcePlaylistIds('live'))->toBe([$source->id, $extra->id])
        ->and($sports->sourcePlaylistIds('live'))->toBe([$source->id])
        ->and($family->sourcePlaylistIds('vod'))->toBe([$source->id, $extra->id])
        ->and($sports->sourcePlaylistIds('vod'))->toBe([]);

    $familyUrls = PlaylistFacade::getUrls($family);
    $sportsUrls = PlaylistFacade::getUrls($sports);
    expect($familyUrls['m3u'])->not->toBe($sportsUrls['m3u'])
        ->and($familyUrls['epg'])->not->toBe($sportsUrls['epg']);

    $familyOutput = $this->get($familyUrls['m3u'])->assertOk()->streamedContent();
    expect($familyOutput)->toContain('tvg-name="Sports TV"', 'tvg-name="Family TV"');
    expect($this->get($sportsUrls['m3u'])->assertOk()->streamedContent())
        ->toContain('tvg-name="Sports TV"')
        ->not->toContain('tvg-name="Family TV"');

    $sports->delete();
    expect($family->refresh()->sourcePlaylistIds())->toBe([$source->id, $extra->id])
        ->and(PlaylistFacade::getUrls($family))->toBe($familyUrls);
});
