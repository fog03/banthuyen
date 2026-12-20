<script setup lang="ts">
import { computed, ref } from 'vue'
import { Ban, Crosshair, Shield, Waves } from 'lucide-vue-next'
import { alphabet, coord, occupied, shipLengths, type Draft } from './targeting'
import { seaSurface } from './water'
import Vessel from './Vessel.vue'
import type { Player, Entry, Lang, ViewProps } from './types'

const props = withDefaults(defineProps<{
    player?: Player
    fleet: Draft
    blocked: number[]
    lang: Lang
    map: number
    settings: ViewProps['settings']
    deploy?: boolean
    interactive?: boolean
    selected?: number[]
    preview?: number[]
    invalid?: boolean
    anchor?: number
    picked?: number
    scanned?: number[]
    event?: Entry | null
}>(), {
    selected: () => [], preview: () => [], scanned: () => [], picked: -1, anchor: -1
})
const emit = defineEmits<{
    hover: [cell: number]
    pick: [cell: number]
    drag: [e: PointerEvent, cell: number]
}>()
const surface = seaSurface()
const grid = ref<HTMLElement>()
const cursor = ref(0)
function hitTest(x: number, y: number) {
    const bounds = grid.value?.getBoundingClientRect()
    if (!bounds || x < bounds.left || y < bounds.top || x >= bounds.right || y >= bounds.bottom) return -1
    return Math.floor(10 * (x - bounds.left) / bounds.width) + Math.floor(10 * (y - bounds.top) / bounds.height) * 10
}
defineExpose({hitTest})
function navigate(e: KeyboardEvent) {
    const moves: Record<string, number> = {ArrowDown: 10, ArrowUp: -10, ArrowLeft: -1, ArrowRight: 1}
    const delta = moves[e.key]
    if (!delta) return
    e.preventDefault()
    const next = cursor.value + delta
    if (next < 0 || next > 99 || (Math.abs(delta) === 1 && Math.floor(next / 10) !== Math.floor(cursor.value / 10))) return
    cursor.value = next
    grid.value?.querySelector<HTMLButtonElement>('[data-cell="' + next + '"]')?.focus({preventScroll:true})
    emit('hover', next)
}
const vessels = computed(() => {
    const fleet = [...props.fleet]
    for (const wreck of props.player?.sunk ?? []) {
        const cells = [...wreck.cells].sort((a, b) => a - b)
        fleet[wreck.ship] = { cell: cells[0], vertical: cells[1] - cells[0] === 10 }
    }
    return fleet.flatMap((part, index) => {
        if (!part) return []
        const {cell, vertical} = part
        const length = shipLengths[index]
        const sunk = props.player?.sunk.some(s => s.ship === index)
        return [{
            index, sunk, style: {
                left: (cell % 10) * 10 + (vertical ? 5 : length * 5) + '%',
                top: Math.floor(cell / 10) * 10 + (vertical ? length * 5 : 5) + '%',
                width: length * 10 + '%',
                transform: 'translate(-50%, -50%) rotate(' + (vertical ? 90 : 0) + 'deg)'
            }
        }]
    })
})
const cells = computed(() => {
    const hits = new Map(props.player?.shots.map(shot => [shot.cell, shot.result]))
    const own = occupied(props.fleet)
    const labels = props.lang === 'vi'
        ? {hit: 'trúng', miss: 'trượt', sunk: 'chìm', blocked: 'phong tỏa', fresh: 'chưa bắn', ship:'tàu'}
        : {hit: 'hit', miss: 'miss', sunk: 'sunk', blocked: 'blocked', fresh: 'unexplored', ship:'ship'}
    return Array.from({length:100}, (_, i) => {
        const hit = hits.get(i)
        const blocked = props.blocked.includes(i)
        const ship = own.get(i)
        const effect = props.event?.cells.includes(i)
        const absorbed = props.event?.absorbed.includes(i)
        const blast = !absorbed && effect && !!hit && (props.event?.type === 'fire' || !!props.event?.hits || !!props.event?.absorbed.length || props.event?.cells.length === 3 || props.event?.cells.length === 5)
        return {
            i, hit, blocked, absorbed, effect, blast, ship, label: coord(i) + ', ' + labels[hit ?? (blocked ? 'blocked' : ship != null ? 'ship' : 'fresh')],
            css: {
                picked: ship === props.picked, preview: props.preview.includes(i), selected: props.selected.includes(i),
                invalid: props.invalid && props.preview.includes(i), jam: props.player?.jam?.includes(i),
                sonar: props.scanned.includes(i), buoy: props.player?.shield === i, strike: hit === 'hit' || hit === 'sunk',
                wreck: hit === 'sunk', locked: blocked, water: hit === 'miss'
            }
        }
    })
})
</script>

<template>
    <div class="arena" :class="['sea-'+map, {deployed:deploy, animate:settings.animation, active:interactive}]"
         :style="{'--water':surface}">
        <div class="col-axis"><span v-for="i in 10" :key="i">{{ i }}</span></div>
        <div class="row-axis"><span v-for="letter in alphabet" :key="letter">{{ letter }}</span></div>
        <div class="surface" ref="grid" @pointerleave="emit('hover',-1)" @keydown="navigate" @focusout="emit('hover',-1)">
            <div v-if="settings.animation && !deploy && !fleet.length" class="scope"></div>
            <div class="vessels" aria-hidden="true">
                <div v-for="vessel in vessels" :key="vessel.index" class="vessel" :style="vessel.style"
                    :class="{wrecked:vessel.sunk, rising:picked===vessel.index}">
                    <Vessel :index="vessel.index" :render3d="settings.graphics" />
                </div>
            </div>
            <button v-for="c in cells" :key="c.i" class="chart-cell" type="button" :class="c.css"
                :data-cell="c.i" :aria-label="c.label" :aria-pressed="selected.includes(c.i)"
                :tabindex="interactive && c.i===cursor ? 0 : -1" :aria-disabled="!interactive"
                @pointerenter="interactive && emit('hover',c.i)"
                @pointerdown="deploy && emit('drag',$event,c.i)"
                @focus="cursor=c.i"
                @click="interactive && (!deploy || $event.detail===0) && emit('pick',c.i)">
                <Ban v-if="c.blocked" class="obstacle"/>
                <Waves v-if="c.css.jam" class="waves"/>
                <Shield v-if="c.css.buoy" class="shield"/>
                <i v-if="c.hit" class="marker" :class="'mark-'+c.hit"></i>
                <Crosshair class="sight" v-if="anchor===c.i && !deploy"/>
                <span v-if="settings.animation && c.effect" :key="event?.turn" class="effect"
                    :class="!c.blast ? 'pulse' : c.hit==='miss' ? 'spray' : 'detonate'">
                    <span v-if="c.blast" class="missile"></span>
                    <span class="fountain"></span>
                </span>
            </button>
            <div class="weather"></div>
            <span v-for="k in 4" :key="k" class="corner" :class="'p'+k"></span>
        </div>
    </div>
</template>

<style scoped>
.arena{--deep:#031728;--sea:#0b4464;--light:#188797;--grid:#97e5ff4d;--measure:#b8d2e0;--reticle:#f9cf78;position:relative;isolation:isolate;width:100%;aspect-ratio:1;container-type:inline-size;font-family:'Consolas',monospace;user-select:none;-webkit-user-select:none}
.sea-1{--deep:#09304a;--sea:#206584;--light:#6699ab;--grid:#cdfaff63}
.sea-2{--deep:#0c1e2a;--sea:#324f5c;--light:#6d8f89;--grid:#bde0e554}
.sea-3{--deep:#020721;--sea:#122a58;--light:#30558a;--grid:#a4cfff57}
.sea-4{--deep:#1c1223;--sea:#493346;--light:#96574d;--grid:#ffbbb24a}
.col-axis,.row-axis{position:absolute;display:grid;color:var(--measure);line-height:1;font-size:clamp(10px,2.74cqw,15px)}
.col-axis{top:0;left:5%;height:5%;right:0;grid-template-columns:repeat(10,1fr)}
.row-axis{top:5%;left:0;bottom:0;width:5%;grid-template-rows:repeat(10,1fr)}
.col-axis span,.row-axis span{display:grid;place-items:center}
.surface{position:absolute;inset:5% 0 0 5%;isolation:isolate;display:grid;grid-template-columns:repeat(10,minmax(0,1fr));grid-template-rows:repeat(10,minmax(0,1fr));border:1px solid #84cada8a;background:radial-gradient(ellipse 88% 89% at 8% 5%,var(--light),transparent 61%),linear-gradient(140deg,var(--sea),var(--deep) 75%,var(--sea));box-shadow:0 0 0 3px #071e2f,0 0 0 4px #80bed736,inset 0 0 12cqw #00112796,0 .6rem 2rem #0004}
.deployed .surface{touch-action:none}
.surface::before,.surface::after,.weather{content:'';position:absolute;inset:0;pointer-events:none}
.surface::before{mix-blend-mode:soft-light;background:var(--water) 0 0/448px;opacity:.92}
.surface::after{mix-blend-mode:screen;background:var(--water) 0 0/289px;opacity:.105}
.animate .surface::before{animation:flow 70s linear infinite}
.animate .surface::after{animation:drift 45s linear infinite}
@keyframes flow{to{background-position:448px 448px}}
@keyframes drift{to{background-position:-289px 289px}}
.scope{position:absolute;inset:3%;border-radius:50%;background:repeating-radial-gradient(closest-side,transparent 0 24.6%,#a2fcff22 24.7% 25%),conic-gradient(from 0deg,transparent 288deg,#63e5f61f 359.4deg,#7cf8ff5e 359.6deg,transparent);animation:sweep 9s linear infinite;pointer-events:none}
@keyframes sweep{to{transform:rotate(360deg)}}
.sea-1 .weather,.sea-4 .weather{background:radial-gradient(circle at 29% 28%,#fdffffbb 0 1px,transparent 1.4px) 0 0/71px 57px,radial-gradient(circle at 74% 78%,#fff6 0 .9px,transparent 1px) 0 0/71px 57px;opacity:.66}
.sea-4 .weather{background:radial-gradient(circle at 24% 35%,#ffbb68aa 0 1.3px,transparent 2px) 0 0/71px 57px}
.sea-2 .weather{background:linear-gradient(111deg,transparent 47%,#bdedff78 49%,transparent 51%) 0 0/71px 57px;opacity:.28}
.sea-3 .weather{box-shadow:inset 0 0 8cqw #111031aa}
.animate.sea-1 .weather{animation:weather 5s linear infinite}
.animate.sea-4 .weather{animation:weather 5s reverse linear infinite}
.animate.sea-2 .weather{animation:weather .65s linear infinite}
@keyframes weather{to{background-position:-71px 114px}}
.corner{position:absolute;width:3.2%;aspect-ratio:1;border:solid #bfecf6;border-width:2px 0 0 2px;pointer-events:none}
.p1{left:-3px;top:-3px}.p2{right:-3px;top:-3px;transform:rotate(90deg)}.p3{right:-3px;bottom:-3px;transform:rotate(180deg)}.p4{left:-3px;bottom:-3px;transform:rotate(270deg)}
.vessels{position:absolute;inset:0;pointer-events:none}
.vessel{position:absolute;height:10%;filter:drop-shadow(0 1px 2px #00101e)}
.vessel::before{position:absolute;content:'';inset:21% 2%;background:#acdcff3b;filter:blur(3px);border-radius:50%}
.wrecked{opacity:.44;filter:grayscale(.55)}
.animate .wrecked{animation:sink 1.5s both}
@keyframes sink{from{opacity:1;filter:brightness(1.7)}to{opacity:.44;filter:grayscale(.55)}}
.rising{filter:drop-shadow(0 0 4px #46d4fa)}
.surface .chart-cell{position:relative;display:grid;place-items:center;min-width:0;min-height:0;width:100%;height:100%;padding:0;border:0;border-radius:0;box-shadow:inset -1px -1px var(--grid);background:transparent;cursor:default;color:inherit;touch-action:manipulation;line-height:1;-webkit-tap-highlight-color:transparent;outline:none}
.chart-cell:nth-of-type(10n){box-shadow:inset 0 -1px var(--grid)}
.chart-cell:nth-of-type(n+91){box-shadow:inset -1px 0 var(--grid)}
.chart-cell:nth-of-type(100){box-shadow:none}
.chart-cell::before{position:absolute;content:'';top:-1.5px;left:-1.5px;width:2.5px;height:2.5px;background:#b1deff89;pointer-events:none}
.active .chart-cell{cursor:crosshair}
.deployed .chart-cell{touch-action:none}
.deployed .chart-cell.picked{cursor:grab}
.chart-cell:focus-visible{outline:2px solid white;outline-offset:-2px;z-index:3}
.chart-cell.locked{background:repeating-linear-gradient(-45deg,#0002 0 3px,#0006 3px 6px);cursor:not-allowed}
.chart-cell.picked{background:#5bf0ff19;box-shadow:inset 0 0 0 1px #7beafa78}
.chart-cell.jam,.chart-cell.sonar{background:#57cb9d35;box-shadow:inset 0 0 0 1px #82fbd94d}
.chart-cell.strike{background:#cf38164a;box-shadow:inset 0 0 0 1px #ff835f88}
.chart-cell.wreck{background:repeating-linear-gradient(-45deg,#d8311e22 0 4px,#a61c1c55 4px 8px);box-shadow:inset 0 0 0 1px #ff6c5eab}
.chart-cell.preview{background:#85edff42;box-shadow:inset 0 0 0 1px #86e8ef}
.chart-cell.invalid{background:#ff6f7442;box-shadow:inset 0 0 0 1px #ff7b80;cursor:not-allowed}
.chart-cell.selected{background:#ffb93c55;box-shadow:inset 0 0 0 2px var(--reticle),0 0 10px #ffbe423d}
.obstacle,.shield,.sight,.waves{position:absolute;pointer-events:none;width:56%;height:56%;color:#bdd4dcad;filter:drop-shadow(0 1px 1px #081b2a)}
.shield{color:#a3ffe9;fill:#135271d1;width:72%;height:72%}.waves{color:#a3ffe9}
.sight{color:var(--reticle);width:78%;height:78%;z-index:2}
.marker{pointer-events:none;position:absolute;display:block;width:45%;height:45%;filter:drop-shadow(0 1px 2px #000a)}
.mark-miss{border:clamp(1px,.56cqw,3px) solid #a5d4e4;border-radius:50%;width:28%;height:28%;background:#103d58d9}
.mark-hit{background:radial-gradient(circle,#fff4ab 6%,#ffba4a 22%,#ff5c2f 47%,#951406 69%,transparent 70%);box-shadow:0 0 2cqw #ff7d33;border-radius:50%}
.animate .mark-hit:before{content:'';position:absolute;inset:0;border-radius:100%;background:#130d10;filter:blur(.53cqw);animation:smoke 1.95s linear infinite}
@keyframes smoke{from{opacity:.44;transform:translateY(-70%)}to{opacity:0;transform:translate(83%,-151%) scale(1.68)}}
.mark-sunk::before,.mark-sunk::after{content:'';background:#ffa18a;position:absolute;inset:-12% 40% -12%;transform:rotate(45deg);box-shadow:0 0 5px #f31}
.mark-sunk::after{transform:rotate(-45deg)}
.effect{color:#ff944a;position:absolute;inset:0;pointer-events:none;z-index:5}
.effect.spray{color:#d3f8ff}.effect.pulse{color:#80fff4}
.effect:before,.effect:after{content:'';position:absolute;inset:15%;border:2px solid currentColor;border-radius:50%;animation:ripple 1.02s .29s ease-out both}
.effect:after{animation-delay:.43s}
@keyframes ripple{from{opacity:0;transform:scale(.1)}15%{opacity:1}to{opacity:0;transform:scale(3)}}
.fountain{position:absolute;inset:8%;background:radial-gradient(white 15%,currentColor 38%,transparent 72%);animation:impact .65s .29s both}
.spray .fountain{top:-49%;border-radius:50%;transform-origin:50% 90%;filter:blur(.19cqw)}
@keyframes impact{from{opacity:0;transform:scale(.1)}22%{opacity:1;transform:scale(1.62)}to{opacity:0;transform:scale(.95) translateY(-56%)}}
.missile{position:absolute;left:45%;bottom:50%;width:10%;height:145%;border-radius:0 0 50% 50%;background:linear-gradient(transparent,#ffe78e 85%,white);filter:drop-shadow(0 0 3px #ffb254);animation:salvo .31s ease-in both;transform-origin:50% 100%}
@keyframes salvo{from{transform:rotate(-20deg) translateY(-13cqw);opacity:0}15%,91%{opacity:1}to{transform:rotate(-20deg);opacity:0}}
</style>
