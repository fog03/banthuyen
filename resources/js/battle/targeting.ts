import type { FleetPart } from './types'

export const maps = ['Open Ocean', 'Frozen Strait', 'Storm Horizon', 'Midnight Waters', 'Crimson Archipelago']
export const commanders = ['Vanguard', 'Specter', 'Sentinel', 'Tempest', 'Leviathan', 'Phantom']
export const abilities = {
    vi: ['Loạt đạn', 'Quét sonar', 'Lá chắn', 'Gây nhiễu', 'Hỏa lực chữ thập', 'Tín hiệu giả'],
    en: ['Barrage', 'Sonar scan', 'Shield', 'Jamming', 'Crossfire', 'Decoy']
}
export const vesselNames = {
    vi: ['Tàu sân bay', 'Thiết giáp hạm', 'Tàu tuần dương', 'Tàu ngầm', 'Tàu khu trục'],
    en: ['Carrier', 'Battleship', 'Cruiser', 'Submarine', 'Destroyer']
}
export const cost = [4, 2, 2, 2, 6, 1]
export const cooldown = [3, 2, 3, 2, 4, 1]
export const maxUses = [3, 4, 3, 4, 2, 4]
export const shipLengths = [5, 4, 3, 3, 2]
export const alphabet = 'ABCDEFGHIJ'
export function coord(cell: number) {
    return cell >= 0 && cell < 100 ? alphabet[Math.floor(cell / 10)] + (cell % 10 + 1) : '—'
}

export function line(origin: number, vertical: boolean, length: number): number[] {
    if (origin < 0 || origin >= 100) return []
    const bound = vertical ? 10 - Math.floor(origin / 10) : 10 - (origin % 10)
    return Array.from({ length: Math.min(length, bound) }, (_, i) => origin + i * (vertical ? 10 : 1))
}

export type Draft = (FleetPart | null)[]
export function occupied(fleet: Draft, ignore?: number) {
    const ids = new Map<number, number>()
    fleet.forEach((part, id) => {
        if (id === ignore || !part) return
        for (const cell of line(part.cell, part.vertical, shipLengths[id])) ids.set(cell, id)
    })
    return ids
}

export function canPlace(fleet: Draft, blocked: number[], id: number, part: FleetPart) {
    const cells = line(part.cell, part.vertical, shipLengths[id])
    if (cells.length !== shipLengths[id]) return false
    const used = occupied(fleet, id)
    return cells.every(cell => !used.has(cell) && !blocked.includes(cell))
}

export function randomFleet(blocked: number[]): Draft {
    const parts: Draft = []
    for (const [id] of shipLengths.entries()) {
        const options: FleetPart[] = []
        for (let cell = 0; cell < 100; cell++) {
            for (const vertical of [false, true]) {
                const part = { cell, vertical }
                if (canPlace(parts, blocked, id, part)) options.push(part)
            }
        }
        if (!options.length) return Array(5).fill(null)
        parts.push(options[Math.floor(Math.random() * options.length)])
    }
    return parts
}

export function footprint(cell: number, ability: number, vertical: boolean, blocked: number[]) {
    if (cell < 0 || cell >= 100 || ability === 5) return []
    if (ability === 0) return line(cell, vertical, 3)
    if (![1, 3, 4].includes(ability)) return [cell]
    const cells: number[] = []
    const x = cell % 10
    const y = Math.floor(cell / 10)
    for (let j = y - 1; j <= y + 1; j++) {
        for (let i = x - 1; i <= x + 1; i++) {
            if (i < 0 || i > 9 || j < 0 || j > 9) continue
            if (ability === 4 && i !== x && j !== y) continue
            if (ability !== 4 && blocked.includes(10 * j + i)) continue
            cells.push(10 * j + i)
        }
    }
    return cells
}
