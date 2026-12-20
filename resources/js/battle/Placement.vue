<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch, onMounted } from 'vue'
import { ArrowLeft, Check, ChevronRight, MapPin, RotateCw, Ship, Shuffle, Undo2 } from 'lucide-vue-next'
import { abilities, canPlace, commanders, coord, cost, line, maps, occupied, randomFleet, shipLengths, vesselNames, type Draft } from './targeting'
import type { FleetPart, ViewProps } from './types'
import SeaGrid from './SeaGrid.vue'
import Vessel from './Vessel.vue'

const props = defineProps<ViewProps>()
const emit = defineEmits<{
    action: [payload: {type:'ready',fleet:FleetPart[]}]
    back: []
    sound: [name: string]
}>()
const t = (vi: string, en: string) => props.lang === 'vi' ? vi : en
const player = computed(() => props.room.players.find(p => p.id === props.me)!)
const fleet = ref<Draft>(player.value.fleet.length === 5
    ? player.value.fleet.map(part => ({...part}))
    : randomFleet(props.room.blocked))
const selected = ref(0)
const vertical = ref(fleet.value[0]?.vertical ?? false)
const hovered = ref(-1)
const grid = ref<InstanceType<typeof SeaGrid>>()
const occupiedBy = computed(() => occupied(fleet.value))
const count = computed(() => fleet.value.filter(Boolean).length)
const warning = ref('')
const preview = computed(() => hovered.value < 0 ? [] : line(hovered.value,vertical.value,shipLengths[selected.value]))
const invalid = computed(() => hovered.value >= 0 && !canPlace(fleet.value,props.room.blocked,selected.value,{cell:hovered.value,vertical:vertical.value}))
const display = computed(() => fleet.value[selected.value])
let warningTimeout: number | undefined

watch(() => [props.room.map,props.room.mode], () => {
    if (props.room.blocked.some(c => occupiedBy.value.has(c))) {
        shuffle()
        notify(t('Bản đồ đã đổi. Hạm đội vừa được xếp lại.', 'Map changed. Fleet repositioned.'))
    }
})
function notify(text: string) {
    window.clearTimeout(warningTimeout)
    warning.value = text
    warningTimeout = window.setTimeout(() => { warning.value = '' }, 3200)
}
function select(index: number) {
    warning.value = ''
    selected.value = index
    vertical.value = fleet.value[index]?.vertical ?? false
    hovered.value = -1
}
function shuffle() {
    fleet.value = randomFleet(props.room.blocked)
    select(0)
    emit('sound','click')
}
function reset() {
    fleet.value = Array(5).fill(null)
    select(0)
}
function rotate() {
    const old = display.value
    const next = !vertical.value
    if (old) {
        const part = {cell: old.cell, vertical:next}
        if (!canPlace(fleet.value,props.room.blocked,selected.value,part)) {
            notify(t('Không đủ chỗ xoay. Hãy di chuyển tàu trước.', 'Move the ship to make space to rotate.'))
            return
        }
        fleet.value[selected.value] = part
    }
    warning.value = ''
    vertical.value = next
    emit('sound','click')
}
function place(cell: number) {
    const part = { cell, vertical: vertical.value }
    if (!canPlace(fleet.value,props.room.blocked,selected.value,part)) {
        notify(t('Ô bị chặn, tàu chồng lên nhau hoặc vượt ranh giới.', 'Blocked, overlapping or outside the chart.'))
        return
    }
    fleet.value[selected.value] = part
    const next = fleet.value.indexOf(null)
    if (next !== -1) select(next)
    hovered.value = -1
    warning.value = ''
    emit('sound','click')
}
function chooseCell(cell: number) {
    const id = occupiedBy.value.get(cell)
    if (id === undefined) place(cell)
    else if (id === selected.value) rotate()
    else select(id)
}

// Capture movement on the window so rack-to-chart and touch drags work
// equally well, even if the pointer leaves the chart for a moment.
let drag: {id: number, x: number, y: number, offset: number, from: number, rotate: boolean, moving: boolean} | undefined
function begin(e: PointerEvent, from: number, rackId?: number) {
    if (!e.isPrimary || e.button !== 0 || props.busy) return
    const index = rackId ?? occupiedBy.value.get(from)
    const rotate = index === selected.value && rackId == null
    if (index !== undefined) select(index)
    drag = {
        id: e.pointerId, x: e.clientX, y: e.clientY,
        offset: index !== undefined && rackId == null ? from - fleet.value[index]!.cell : 0,
        from, rotate, moving:false
    }
    if (from !== -1) hovered.value = from - drag.offset
}
function cursorAt(e: PointerEvent) {
    const c = grid.value?.hitTest(e.clientX,e.clientY) ?? -1
    if (!drag || c < 0 || (!vertical.value && drag.offset > c % 10)) return -1
    return c - drag.offset
}
function move(e: PointerEvent) {
    if (drag?.id !== e.pointerId) return
    if (Math.hypot(e.clientX - drag.x, e.clientY - drag.y) > 5) drag.moving = true
    if (drag.moving) hovered.value = cursorAt(e)
}
function end(e: PointerEvent) {
    if (drag?.id !== e.pointerId) return
    const cell = cursorAt(e)
    const d = drag
    cancel()
    if (d.moving) {
        if (cell >= 0) place(cell)
    } else if (d.from !== -1) {
        if (d.rotate) rotate()
        else if (!occupiedBy.value.has(d.from)) place(d.from)
    }
}
function cancel() {
    drag = undefined
    hovered.value = -1
}
function hover(cell: number) {
    if (drag) return
    hovered.value = occupiedBy.value.has(cell) ? -1 : cell
}
function keydown(e: KeyboardEvent) {
    if (e.key.toLowerCase() === 'r' && !e.repeat && !e.ctrlKey && !e.metaKey && !e.altKey &&
        !(e.target instanceof HTMLInputElement || e.target instanceof HTMLTextAreaElement)) rotate()
}
function ready() {
    if (!props.busy && count.value === 5)
        emit('action',{type:'ready',fleet:fleet.value.filter((s):s is FleetPart => s !== null)})
}
onMounted(() => {
    window.addEventListener('pointermove',move)
    window.addEventListener('pointerup',end)
    window.addEventListener('pointercancel',cancel)
    window.addEventListener('blur',cancel)
    window.addEventListener('keydown',keydown)
})
onBeforeUnmount(() => {
    window.clearTimeout(warningTimeout)
    window.removeEventListener('pointermove',move)
    window.removeEventListener('pointerup',end)
    window.removeEventListener('pointercancel',cancel)
    window.removeEventListener('blur',cancel)
    window.removeEventListener('keydown',keydown)
})
</script>

<template>
    <section class="deployment">
        <header class="heading">
            <button type="button" class="back" @click="emit('back')"><ArrowLeft :size="18"/>{{t('Phòng chờ','Lobby')}}</button>
            <h1>{{t('Bố trí hạm đội','Deploy fleet')}}</h1>
            <span class="zone"><MapPin :size="14"/>{{maps[room.map]}}</span>
        </header>
        <div class="station">
            <aside class="rack">
                <div class="panel-title"><Ship :size="16"/>{{t('Biên đội','Fleet')}}<span>{{count}} / 5</span></div>
                <button v-for="(size, i) in shipLengths" :key="i" type="button"
                    class="rack-item" :class="{current:selected===i}" :aria-pressed="selected===i"
                    :aria-label="vesselNames[lang][i] + ' ' + size"
                    @pointerdown="begin($event,-1,i)" @click="($event.detail === 0) && select(i)">
                    <span class="ship-name">{{vesselNames[lang][i]}}</span>
                    <span class="scale" :style="{width:size*16+'%'}"><Vessel :index="i" :render3d="settings.graphics"/></span>
                    <span class="spaces"><i v-for="n in size" :key="n" :class="{filled:fleet[i]}"></i></span>
                    <Check class="fit" v-if="fleet[i]" :size="15"/>
                </button>
                <div class="hint">{{t('Chọn tàu rồi chạm vào ô đầu tiên, hoặc kéo thả tàu trên bản đồ.', 'Select a ship and tap its starting square, or drag it onto the chart.')}}</div>
            </aside>
            <div class="chart">
                <SeaGrid ref="grid" :fleet="fleet" :map="room.map" :blocked="room.blocked" :lang="lang"
                    :settings="settings" :preview="preview" :invalid="invalid" :picked="selected" :interactive="!busy" deploy
                    @drag="begin" @hover="hover" @pick="chooseCell"/>
                <div class="readout" :class="{bad:invalid || warning}" role="status">
                    <template v-if="warning">{{warning}}</template>
                    <template v-else>
                        <strong>{{vesselNames[lang][selected]}}</strong>
                        <span>{{coord(hovered >= 0 ? hovered : display?.cell ?? -1)}}&ensp;{{vertical ? '↓' : '→'}}&ensp;{{shipLengths[selected]}} {{t('ô','cells')}}</span>
                    </template>
                </div>
            </div>
            <aside class="commands">
                <div class="officer">
                    <div class="portrait" :class="'face-'+player.commander"></div>
                    <div>
                        <span>{{t('Chỉ huy','Commander')}}</span>
                        <h2>{{commanders[player.commander]}}</h2>
                    </div>
                </div>
                <p v-if="room.mode==='tactical'" class="skill">{{abilities[lang][player.commander]}} · {{cost[player.commander]}} {{t('năng lượng','energy')}}</p>
                <div class="tools">
                    <button type="button" @click="rotate"><RotateCw :size="18"/>{{t('Xoay tàu','Rotate')}}<kbd>R</kbd></button>
                    <button type="button" @click="shuffle"><Shuffle :size="18"/>{{t('Ngẫu nhiên','Shuffle')}}</button>
                    <button type="button" @click="reset"><Undo2 :size="18"/>{{t('Đặt lại','Reset')}}</button>
                </div>
                <p class="hint">{{t('Chạm lại tàu đang chọn để xoay 90°. Tàu không thể chồng lên nhau hay vượt ranh giới.', 'Tap a selected ship again to rotate it 90°. Keep ships apart and within bounds.')}}</p>
                <button class="ready" type="button" :disabled="busy || count!==5" @click="ready">
                    {{t('Sẵn sàng','Ready')}}<ChevronRight :size="22"/>
                </button>
            </aside>
        </div>
    </section>
</template>

<style scoped>
.deployment{--type:'Barlow Condensed','Be Vietnam Pro',sans-serif;--cyan:#65deef;--text:#effaff;--outline:#8ccbdf38;min-height:calc(100dvh - var(--bar,66px));padding:0 clamp(14px,3vw,46px) 20px;background:linear-gradient(110deg,#04121de8,#09263aab 45%,#051421e8);color:var(--text);font-size:14px}
.deployment button{display:flex;align-items:center;gap:10px;cursor:pointer;text-align:left}
.deployment button:hover{color:#fff;background-color:#12334b}
.deployment button:focus-visible{outline:2px solid var(--cyan);outline-offset:2px}
.heading{max-width:1430px;display:grid;grid-template-columns:1fr auto 1fr;gap:18px;align-items:center;margin:auto;padding:clamp(13px,2vh,26px) 0}
.heading h1,.officer h2{font:700 clamp(26px,3.9vh,43px)/1.14 var(--type);letter-spacing:.04em;text-transform:uppercase;margin:0}
.back,.zone{display:inline-flex;align-items:center;gap:7px;color:#add1e0;font-weight:500;font-size:13px}
.back{width:max-content;padding:8px 12px;border:1px solid var(--outline)}
.zone{justify-self:end;letter-spacing:.12em;font:600 16px var(--type);text-transform:uppercase}
.station{display:grid;grid-template-columns:minmax(172px,255px) minmax(0,min(54vw,max(405px,calc(100dvh - var(--bar,66px) - 139px)))) minmax(172px,255px);gap:clamp(20px,3vw,56px);align-items:center;justify-content:center;margin:auto;max-width:1540px}
.rack,.commands{background:#061a2cd9;border-block:1px solid var(--outline);box-shadow:0 12px 40px #0209125e}
.panel-title{display:flex;align-items:center;gap:.66em;font:600 17px var(--type);letter-spacing:.06em;text-transform:uppercase;color:var(--cyan);padding:11px 16px}
.panel-title span{margin-left:auto;color:#f2d395;font:600 14px monospace}
button.rack-item{position:relative;width:100%;border:0;border-top:1px solid var(--outline);display:grid;gap:5px;color:#d3e3eb;padding:8px 15px;background:linear-gradient(100deg,#638fb819,transparent);touch-action:none;cursor:grab;user-select:none}
button.rack-item.current{background:linear-gradient(100deg,#3fdaf037,#16405269);box-shadow:inset 3px 0 var(--cyan),inset 0 0 0 1px #74f1ff69;color:white}
.ship-name{font-size:13px;font-weight:600}
.scale{display:block;height:clamp(21px,3vh,38px)}
.spaces{display:flex;gap:3px}
.spaces i{display:block;width:11px;height:4px;background:#587888}
.spaces i.filled{background:#63d3e5}
.fit{position:absolute;right:12px;top:10px;color:#8fdfc2}
.hint{margin:0;padding:14px 16px;color:#a5bfcd;font-size:12px;line-height:1.65}
.chart{min-width:0}
.readout{display:flex;justify-content:space-between;gap:8px;align-items:center;min-height:22px;margin:14px 0 0 5%;color:var(--cyan);font-size:13px}
.readout span{font-family:Consolas,monospace}
.readout.bad{color:#ff9c85}
.commands{padding:18px 14px}
.officer{display:flex;align-items:center;gap:12px}
.officer .portrait{width:clamp(44px,4vw,72px);aspect-ratio:1;border:1px solid #e5c084b3;flex:none}
.officer span{color:#e5c084;font-size:11px;font-weight:600;letter-spacing:.16em;text-transform:uppercase}
.officer h2{font-size:clamp(20px,1.9vw,28px)}
.tools{display:grid;gap:8px;margin-top:22px}
.tools button{border:1px solid var(--outline);font-size:13px;font-weight:500;padding:13px 12px;background:#10304991}
.tools button svg{color:var(--cyan)}
.tools kbd{margin-left:auto;font-size:11px;color:#b8d0db;border:1px solid var(--outline);padding:1px 5px}
.skill{font-size:12px;color:#c7dce4;margin:12px 0 0}
.commands .hint{padding-inline:0}
button.ready{justify-content:center;width:100%;padding:13px;background:linear-gradient(96deg,#f0d799,#d9af68);text-transform:uppercase;letter-spacing:.072em;color:#061725;font:700 21px var(--type);clip-path:polygon(10px 0,100% 0,100% calc(100% - 10px),calc(100% - 10px) 100%,0 100%,0 10px)}
button.ready:hover{color:#0a1b27;filter:brightness(1.12)}
button.ready:disabled{filter:grayscale(.6);opacity:.55;cursor:default}
@media(max-height:730px) and (min-width:851px){.hint{display:none}.tools{margin-bottom:18px}button.rack-item{gap:3px}}
@media(max-width:1030px){.tools kbd{display:none}.station{gap:18px}.deployment{padding-inline:18px}}
@media(max-width:850px){
.deployment{padding:0 13px 18px}
.heading{max-width:580px;grid-template-columns:auto 1fr;gap:12px;padding:12px 0}
.heading h1{font-size:clamp(20px,5.4vw,26px);justify-self:end}.back{font-size:12px;padding:6px 9px;gap:6px}
.station{display:flex;flex-direction:column;gap:11px;max-width:min(560px,100%);align-items:stretch}
.zone,.panel-title,.ship-name,.hint,.officer,.skill,.fit{display:none}
.rack{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:3px;border:none}
button.rack-item{padding:7px 1px 6px;border:1px solid var(--outline);display:flex;flex-direction:column;justify-content:center;gap:3px}
.scale{height:18px}.spaces i{width:7px;height:3px}
.chart{width:calc(100% - 7px)}
.readout{font-size:12px;margin-left:0}
.commands{padding:0;background:none;border:none;display:grid;gap:10px}
.tools{grid-template-columns:repeat(3,1fr);gap:6px;margin-top:0}
.tools button{justify-content:center;gap:6px;padding:10px 1px;font-size:12px}
button.ready{font-size:19px;padding:11px}
}
</style>
