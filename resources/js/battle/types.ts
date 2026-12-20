export type Lang = 'vi' | 'en'
export type FleetPart = { cell: number, vertical: boolean }
export type Shot = { cell: number, by: number, result: 'miss' | 'hit' | 'sunk' }
export type Scan = { target: number, cells: number[], count: number | null }
export interface Player {
    id: number
    name: string
    avatar: number
    commander: number
    ready: boolean
    connected: boolean
    disconnectedAt: number | null
    alive: boolean
    rank: number | null
    fleet: FleetPart[]
    shots: Shot[]
    sunk: { ship: number, cells: number[] }[]
    shield?: number | null
    jam?: number[]
    decoy?: boolean
    scans?: Scan[]
    remaining: number
    hits: number
    attempts: number
    energy: number
    cooldown: number
    uses: number
}
export interface Entry {
    turn: number
    id: number
    target: number | null
    type: 'fire' | 'ability' | 'timeout' | 'leave' | 'disconnect'
    cells: number[]
    hits: number
    sunk: number[]
    absorbed: number[]
    at: number
}
export interface Room {
    code: string
    name: string
    capacity: 2 | 3
    private: boolean
    ranked: boolean
    mode: 'standard' | 'tactical'
    map: number
    host: number
    phase: 'LOBBY' | 'IN_PROGRESS' | 'FINISHED' | 'ABANDONED'
    players: Player[]
    chat: { id: number, text: string, at: number }[]
    turn: number
    current: number
    followUp: boolean
    deadline: number
    order: number[]
    log: Entry[]
    blocked: number[]
    startedAt: number | null
    endedAt: number | null
}

export interface ViewProps {
    room: Room
    me: number
    lang: Lang
    now: number
    busy: boolean
    settings: {graphics: boolean, animation: boolean, shake: boolean}
}
