<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Services\MatchmakingService;
use App\Services\RoomService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class RoomController
{
    private const POOL = ['capacity'=>'required|integer|in:2,3', 'mode'=>'required|in:standard,tactical',
        'ranked'=>'required|boolean'];
    private const OPTIONS = ['name'=>'required|string|max:50', 'map'=>'required|integer|between:0,4',
        'private'=>'required|boolean'];

    public function index(): array
    {
        return ['rooms'=>MatchmakingService::discover()->map(fn(Room $r) =>
            Arr::only($r->state, ['code','name','capacity','mode','map','ranked']) +
            ['count'=>count($r->state['players'])])->values()];
    }

    public function quick(Request $request): array
    {
        $user = AccountController::user($request);
        $options = $request->validate(self::POOL);
        return RoomService::snapshot(MatchmakingService::quick($user, $options), $user->id);
    }

    public function create(Request $request): array
    {
        $user = AccountController::user($request);
        $options = $request->validate(self::POOL+self::OPTIONS);
        return DB::transaction(function () use ($options,$user) {
            RoomService::lockUser($user->id);
            return RoomService::snapshot(RoomService::create($options,$user), $user->id);
        }, 4);
    }

    public function join(Request $request, string $code): array
    {
        $user = AccountController::user($request);
        return DB::transaction(function () use ($user,$code) {
            RoomService::lockUser($user->id);
            $room = Room::where('code', strtoupper($code))->lockForUpdate()->firstOrFail();
            return RoomService::snapshot(RoomService::join($room,$user), $user->id);
        }, 4);
    }

    public function rematch(Request $request, string $code): array
    {
        $user = AccountController::user($request);
        return DB::transaction(function () use ($user,$code) {
            RoomService::lockUser($user->id);
            $old = Room::where('code',$code)->lockForUpdate()->firstOrFail();
            $ids = array_column($old->state['players'],'id');
            if ($old->phase !== 'FINISHED' || !in_array($user->id, $ids,true)) throw new DomainException('room_closed');
            $next = DB::table('rematches')->where('room_id',$old->id)->value('next_id');
            if ($next) {
                $room = RoomService::join(Room::lockForUpdate()->findOrFail($next),$user);
            } else {
                $options = Arr::only($old->state,['name','map','mode','capacity','ranked']);
                $room = RoomService::create($options+['private'=>true], $user, $ids);
                DB::table('rematches')->insert(['room_id'=>$old->id,'next_id'=>$room->id]);
            }
            return RoomService::snapshot($room,$user->id);
        }, 4);
    }

    public function current(Request $request): array
    {
        $id = AccountController::user($request)->id;
        $room = RoomService::active($id);
        return $room ? RoomService::snapshot($room,$id) : ['room'=>null];
    }

    public function show(Request $request, string $code): array
    {
        $id = AccountController::user($request)->id;
        return RoomService::snapshot(Room::where('code',$code)->firstOrFail(), $id);
    }

    public function action(Request $request, string $code): array
    {
        $id = AccountController::user($request)->id;
        $request->validate(['type'=>'required|string|max:24','nonce'=>'required_unless:type,ping,disconnect|string|max:64']);
        return RoomService::action($code, $id, $request->only(['type','text','fleet','commander','map','turn','target','cell','vertical']), $request->input('nonce'));
    }
}
