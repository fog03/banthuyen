// Node 22+. Run against a disposable test database with the HTTP server and
// Reverb running. This creates real guest accounts and two completed matches.
import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import { setTimeout as delay } from 'node:timers/promises'

const base = new URL(process.env.NAVAL_URL || 'http://127.0.0.1:8090')
const fleet = [0, 30, 40, 50, 60].map(cell => ({ cell, vertical: false }))
const targets = fleet.flatMap(({ cell }, i) =>
  Array.from({ length: [5, 4, 3, 3, 2][i] }, (_, offset) => cell + offset))

async function api(client, path, input, status = 200, code) {
  const method = input === undefined ? 'GET' : 'POST'
  const response = await fetch(new URL('/api/' + path, base), {
    method,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(client && { Authorization: 'Bearer ' + client.token }),
    },
    body: input === undefined ? undefined : JSON.stringify(input),
    signal: AbortSignal.timeout(15000),
  })
  const data = await response.json().catch(() => null)
  const label = method + ' ' + path + ': ' + (data?.error || data?.message || response.status)
  assert.equal(response.status, status, label)
  if (code) assert.ok([code].flat().includes(data?.error), label)
  return data
}

/** Keep events that arrive before the HTTP response that triggered them. */
function subscribeToReverb(signal, code) {
  const url = new URL('/app/' + signal.key + '?protocol=7&client=js&version=8.4.0&flash=false', base)
  url.protocol = base.protocol === 'https:' ? 'wss:' : 'ws:'
  if (signal.port) url.port = String(signal.port)
  const channel = 'private-fleet.' + code
  const ws = new WebSocket(url, { headers: { Origin: base.origin } })
  const events = []
  let failure = null
  ws.addEventListener('error', () => { failure = new Error('Reverb connection failed at ' + url.host) })
  ws.addEventListener('close', () => { failure ||= new Error('Reverb closed the socket') })
  ws.addEventListener('message', message => {
    try {
      const { event, data, channel: received } = JSON.parse(message.data)
      const body = typeof data === 'string' && data.length ? JSON.parse(data) : data
      if (event === 'pusher:ping') {
        ws.send(JSON.stringify({ event: 'pusher:pong', data: {} }))
        return
      }
      if (event === 'pusher:error') throw new Error('Reverb: ' + body.message)
      if (received) assert.equal(received, channel)
      if (event === 'changed') {
        // WebSocket traffic must contain only an opaque revision number.
        assert.deepEqual(Object.keys(body), ['version'])
        assert.ok(Number.isInteger(body.version))
      }
      events.push({ event, body })
    } catch (error) {
      failure = error
    }
  })
  async function wait(name, version) {
    const deadline = Date.now() + 8000
    do {
      if (failure) throw failure
      const found = events.find(e => e.event === name && (version == null || e.body.version === version))
      if (found) return found.body
      await delay(20)
    } while (Date.now() < deadline)
    throw new Error('Reverb did not deliver ' + name + ' on ' + channel)
  }
  return {
    async authenticate(member, outsider) {
      const { socket_id } = await wait('pusher:connection_established')
      const request = { channel_name: channel, socket_id }
      await api(outsider, 'subscribe', request, 403)
      const { auth } = await api(member, 'subscribe', request)
      assert.ok(auth)
      ws.send(JSON.stringify({ event: 'pusher:subscribe', data: { channel, auth } }))
      await wait('pusher_internal:subscription_succeeded')
    },
    changed: version => wait('changed', version),
    close: () => ws.close(),
  }
}

function player(room, id) {
  const p = room.players.find(p => p.id === id)
  assert.ok(p, 'Missing player ' + id)
  return p
}

function checkPrivacy(room, id) {
  assert.ok(!('receipts' in room) && !('invited' in room))
  for (const p of room.players) {
    assert.ok(!('lastSeen' in p))
    if (p.id === id) {
      assert.deepEqual(p.fleet, fleet)
    } else {
      assert.deepEqual(p.fleet, [])
      assert.deepEqual(p.scans, [])
      assert.deepEqual(p.jam, [])
      assert.equal(p.shield, null)
      assert.equal(p.decoy, false)
    }
  }
  for (const event of room.log) assert.ok(!('cell' in event) && !('vertical' in event))
}

async function match(capacity, signal, clients) {
  const seats = clients.slice(0, capacity)
  const [host, peer] = seats
  const outsider = clients[capacity]
  const byId = new Map(seats.map(client => [client.user.id, client]))
  const isPrivate = capacity === 2
  const { room: initial } = await api(host, 'rooms', {
    name: 'Integration ' + randomUUID().slice(0, 8),
    capacity, private: isPrivate, mode: 'standard', ranked: false, map: 0,
  })
  const path = 'rooms/' + initial.code
  const act = (client, type, args = {}, error) =>
    api(client, path + '/actions', { type, nonce: randomUUID(), ...args }, error ? 409 : 200, error)
  const realtime = subscribeToReverb(signal, initial.code)
  try {
    await realtime.authenticate(host, outsider)
    const { rooms } = await api(outsider, 'rooms')
    assert.equal(rooms.some(room => room.code === initial.code), !isPrivate)
    await api(outsider, path, undefined, 409, 'not_member')
    await act(host, 'start', {}, 'not_ready')
    for (const client of seats.slice(1)) {
      const joined = await api(client, path + '/join', {})
      await realtime.changed(joined.version)
      assert.ok(player(joined.room, client.user.id).connected)
    }
    await api(outsider, path + '/join', {}, 409, 'room_full')
    await act(peer, 'start', {}, 'host_only')
    await act(host, 'start', {}, 'not_ready')
    await act(peer, 'commander', { commander: 1 })
    await act(host, 'map', { map: 3 })
    const chat = await act(peer, 'chat', { text: 'Chào hạm đội!' })
    await realtime.changed(chat.version)
    assert.equal((await api(host, path)).room.chat.at(-1).text, 'Chào hạm đội!')
    const overlap = fleet.map(p => ({ ...p }))
    overlap[0].cell = 30
    await act(peer, 'ready', { fleet: overlap }, 'fleet_overlap')
    for (const client of seats) {
      const deployment = await act(client, 'ready', { fleet })
      checkPrivacy(deployment.room, client.user.id)
    }
    await act(peer, 'disconnect')
    await act(host, 'start', {}, 'not_ready')
    await act(peer, 'ping')
    const start = await act(host, 'start')
    await realtime.changed(start.version)
    let room = start.room
    assert.equal(room.phase, 'IN_PROGRESS')
    assert.equal(room.deadline, room.startedAt + 30)
    assert.equal(room.turn, 1)
    assert.deepEqual(new Set(room.order), new Set(byId.keys()))
    await api(outsider, path + '/join', {}, 409, 'room_closed')

    const [winner, ...losers] = room.order
    const shooter = byId.get(winner)
    const firstTarget = byId.get(losers[0])
    const water = Array.from({ length: 100 }, (_, i) => i).filter(i => !targets.includes(i))
    const request = { turn: room.turn, target: losers[0], cell: targets[0], nonce: randomUUID() }
    // Make the renewed deadline distinguishable from the original one.
    await delay(1050)
    // Two retries carrying the same nonce race a request from the wrong seat.
    const [shot, retry] = await Promise.all([
      act(shooter, 'fire', request),
      act(shooter, 'fire', request),
      act(firstTarget, 'fire', { turn: room.turn, target: winner, cell: 98 }, ['wrong_turn', 'stale_turn']),
    ])
    assert.equal(shot.version, retry.version)
    await realtime.changed(shot.version)
    room = shot.room
    assert.equal(room.turn, 2)
    assert.equal(room.current, winner)
    assert.equal(room.deadline, room.log.at(-1).at + 30)
    assert.ok(room.deadline > start.room.deadline)
    assert.equal(player(room, losers[0]).shots.length, 1)
    await act(shooter, 'fire', { ...request, nonce: randomUUID() }, 'stale_turn')
    await act(firstTarget, 'fire', { turn: 2, target: winner, cell: 98 }, 'wrong_turn')
    await act(shooter, 'fire', { turn: 2, target: losers[0], cell: 0 }, 'already_shot')
    const offline = await act(firstTarget, 'disconnect')
    await realtime.changed(offline.version)
    assert.equal(player((await api(shooter, path)).room, losers[0]).connected, false)
    const restored = await act(firstTarget, 'ping')
    await realtime.changed(restored.version)
    const { room: reloaded } = await api(firstTarget, 'current')
    checkPrivacy(reloaded, losers[0])
    assert.equal(player(reloaded, losers[0]).connected, true)
    assert.equal(player(reloaded, losers[0]).shots[0].result, 'hit')
    assert.equal(reloaded.turn, 2)
    assert.equal(reloaded.current, winner)
    assert.equal(reloaded.deadline, room.deadline)

    // Explicitly pass through each surviving seat once and verify the order.
    const missRound = async ids => {
      for (const [i, id] of ids.entries()) {
        assert.equal(room.current, id)
        const target = id === winner ? ids[1] : winner
        const turn = room.turn
        const miss = await act(byId.get(id), 'fire', { turn, target, cell: water.pop() })
        room = miss.room
        checkPrivacy(room, id)
        assert.equal(room.log.at(-1).hits, 0)
        assert.equal(room.current, ids[(i + 1) % ids.length])
        assert.equal(room.turn, turn + 1)
      }
    }

    let lastPing = Date.now()
    for (const [i, loser] of losers.entries()) {
      for (const cell of targets.slice(i === 0 ? 1 : 0)) {
        if (Date.now() - lastPing >= 5000) {
          for (const client of seats) await act(client, 'ping')
          lastPing = Date.now()
        }
        // All clients submit their own authenticated requests. Test coordinates
        // come from this fixture's deployment, never from another private view.
        assert.equal(room.current, winner)
        const turn = room.turn
        const hit = await act(shooter, 'fire', { turn, target: loser, cell })
        room = hit.room
        checkPrivacy(room, winner)
        assert.equal(room.log.at(-1).hits, 1)
        if (room.phase === 'FINISHED') {
          await realtime.changed(hit.version)
        } else {
          assert.equal(room.current, winner)
          assert.equal(room.turn, turn + 1)
          assert.equal(room.deadline, room.log.at(-1).at + 30)
          // End a streak with a miss. In FFA, repeat after changing targets
          // to verify that the eliminated seat is skipped on the next miss.
          if (cell === 1) await missRound([winner, ...losers.slice(i)])
        }
      }
      assert.equal(player(room, loser).rank, capacity - i)
      assert.equal(player(room, loser).remaining, 0)
      assert.equal(player(room, loser).sunk.length, 5)
      const spectator = await api(byId.get(loser), path)
      checkPrivacy(spectator.room, loser)
      if (i + 1 < losers.length) {
        assert.equal(room.phase, 'IN_PROGRESS')
        assert.equal(room.current, winner)
        assert.equal(spectator.room.current, winner)
        await act(byId.get(loser), 'fire', { turn: room.turn, target: winner, cell: 99 }, 'eliminated')
        await act(byId.get(room.current), 'fire', { turn: room.turn, target: loser, cell: 99 }, 'invalid_target')
      }
    }
    assert.equal(room.phase, 'FINISHED')
    assert.equal(room.current, 0)
    assert.equal(room.deadline, 0)
    assert.equal(room.turn, capacity === 2 ? 19 : 39)
    await act(shooter, 'fire', { turn: room.turn, target: losers[0], cell: 90 }, 'not_playing')
    assert.equal(player(room, winner).rank, 1)
    for (const client of seats) {
      const result = (await api(client, 'history')).history.filter(row => row.code === room.code)
      assert.equal(result.length, 1)
      assert.equal(result[0].rank, player(room, client.user.id).rank)
      assert.equal((await api(client, 'current')).room, null)
    }
    console.log('OK', capacity + '-player match', room.code, room.turn, 'turns, private Reverb events, rankings and history')
  } finally {
    realtime.close()
  }
}

const signal = await api(null, 'signal')
const clients = []
for (let i = 0; i < 4; i++) {
  clients.push(await api(null, 'guest', { name: 'Fleet ' + randomUUID().slice(0, 8), avatar: i }))
}
await match(2, signal, clients)
await match(3, signal, clients)
