<?php

namespace App\Http\Controllers\API\V1\Member;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\API\V1\Member\DirectorySearchRequest;
use App\Http\Resources\API\V1\Member\DirectoryAllianceResource;
use App\Http\Resources\API\V1\Member\DirectoryNationResource;
use App\Models\Alliance;
use App\Models\Nation;
use App\Services\GameDirectorySearch;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read-only lookups of the game data this site has synced. Only public game facts are returned.
 */
class DirectoryController extends ApiController
{
    public function __construct(private readonly GameDirectorySearch $search) {}

    public function nations(DirectorySearchRequest $request): AnonymousResourceCollection
    {
        $text = $request->searchText();
        $query = $text === ''
            ? Nation::query()->orderBy('nation_name')
            : $this->search->nations($text);

        return DirectoryNationResource::collection(
            $query
                ->when($request->filled('alliance_id'), fn ($nations) => $nations->where('alliance_id', $request->integer('alliance_id')))
                ->orderBy('id')
                ->with('alliance:id,name,acronym')
                ->paginate($this->perPage($request))
                ->withQueryString(),
        );
    }

    public function nation(int $nation): DirectoryNationResource
    {
        $record = Nation::query()->with('alliance:id,name,acronym')->find($nation);

        abort_if($record === null, Response::HTTP_NOT_FOUND, 'Nation not found.');

        return new DirectoryNationResource($record);
    }

    public function alliances(DirectorySearchRequest $request): AnonymousResourceCollection
    {
        $text = $request->searchText();
        $query = $text === ''
            ? Alliance::query()->orderBy('rank')
            : $this->search->alliances($text);

        return DirectoryAllianceResource::collection(
            $query
                ->orderBy('id')
                ->withCount('nations')
                ->paginate($this->perPage($request))
                ->withQueryString(),
        );
    }

    public function alliance(int $alliance): DirectoryAllianceResource
    {
        $record = Alliance::query()->withCount('nations')->find($alliance);

        abort_if($record === null, Response::HTTP_NOT_FOUND, 'Alliance not found.');

        return new DirectoryAllianceResource($record);
    }
}
