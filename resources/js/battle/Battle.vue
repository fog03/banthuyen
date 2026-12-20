<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import {
    ChevronDown, ChevronRight, Clock3, Crosshair, Flag, MapPin, Radio, RotateCw,
    ScrollText, Ship, Swords, Trophy, WifiOff, X, Zap
} from 'lucide-vue-next'
import type { Entry, Player, ViewProps } from './types'
import {
    abilities, commanders, coord, cost, footprint, maps, maxUses, occupied, vesselNames
} from './targeting'
import { useAnimationManager } from './AnimationManager'
import SeaGrid from './SeaGrid.vue'

const props = defineProps<ViewProps>()
const emit = defineEmits<{
    action: [payload: {type:'fire'|'ability', turn:number, target:number, cell:number, vertical:boolean}]
    sound: [name:string]
    leave: []
    rematch: []
}>()
const t = (vi: string, en: string) => props.lang==='vi' ? vi : en
const player = (id:number) => props.room.players.find(p => p.id === id)!
const mine = computed(() => player(props.me))
const foes = computed(() => props.room.players.filter(p => p.id !== props.me))
const boards = computed(() => [mine.value, ...foes.value])
const results = computed(() => [...props.room.players].sort((a,b) => (a.rank ?? 4) - (b.rank ?? 4)))
const tactical = computed(() => props.room.mode==='tactical')
const admiral = computed(() => mine.value.commander)
const selected = ref(-1)
const hovered = ref({id: -1, cell:-1})
const abilityOn = ref(false)
const vertical = ref(false)
const surrender = ref(false)
const fullLog = ref(false)
const firstFoe = () => (foes.value.find(p => p.alive) ?? foes.value[0])?.id ?? props.me
const targetId = ref(firstFoe())
const mobile = ref(targetId.value)
const {effect, latest, myTurn, seconds, finished, shaking, resultsVisible} = useAnimationManager(props,name => emit('sound',name))
const act = computed(() => myTurn.value && mine.value.alive && mine.value.connected && !props.busy && seconds.value > 0)
const skill = computed(() => abilityOn.value ? admiral.value : -1)
const defense = computed(() => [2,3,5].includes(skill.value))
const target = computed(() => defense.value ? mine.value : player(targetId.value))
const fleet = computed(() => occupied(mine.value.fleet))
const palette = ['#61e1f0','#ffb36c','#c7a9ff']
const color = (id:number) => palette[props.room.players.findIndex(p => p.id===id)]
const rate = (p:Player) => p.attempts ? Math.round(p.hits / p.attempts * 100) + '%' : '—'
const reconnect = (p:Player) => Math.ceil(Math.max(0, 60 - (props.now - (p.disconnectedAt ?? props.now))))
const available = computed(() => {
    const p = mine.value, c = admiral.value
    if (p.shield != null || p.decoy) return t('Đang bật','Active')
    if (p.uses >= maxUses[c]) return t('Đã dùng hết','Depleted')
    if (p.cooldown) return t('Hồi chiêu ', 'Cooldown ') + p.cooldown
    if (p.energy < cost[c]) return t('Cần ','Need ') + cost[c] + ' ⚡'
    return ''
})
const skillGuide = computed(() => [
    t('Chọn ô đầu của 3 ô trống liền nhau.', 'Choose the first of 3 adjacent unexplored cells.'),
    t('Quét số ô tàu trong vùng 3×3.', 'Count ship cells in a 3×3 area.'),
    t('Chọn một ô tàu nguyên vẹn của bạn.', 'Choose an intact cell on your ship.'),
    t('Gây nhiễu sonar trong vùng 3×3 của bạn.', 'Jam scans in a 3×3 area on your chart.'),
    t('Chọn tâm chữ thập gồm 5 ô chưa bắn.', 'Choose the centre of 5 unexplored cells.'),
    t('Đánh lạc hướng lần quét tiếp theo của địch.', 'Distort the next sonar scan against you.')
][admiral.value])
const instruction = computed(() => {
    if (finished.value) return t('Đã kết thúc', 'Match ended')
    if (!mine.value.alive) return t('Bạn đã bị loại · Đang quan sát', 'Eliminated · Spectating')
    if (!myTurn.value) return t('Đang chờ đối thủ', 'Waiting for opponent')
    if (!seconds.value) return t('Hết thời gian', 'Time expired')
    if (abilityOn.value) return skillGuide.value
    if (props.room.followUp) return t('Chọn ô mới để bắn tiếp.', 'Pick a new cell to fire again.')
    return props.room.capacity===3 ? t('Chọn ô trên một trong hai vùng biển địch.', 'Select a cell on either enemy chart.') : t('Chọn tọa độ trên vùng biển địch.', 'Select a cell on the enemy chart.')
})
const turnLabel = computed(() => finished.value ? t('Kết thúc','Finished')
    : props.room.followUp && myTurn.value ? t('Trúng! Bắn tiếp','Hit! Fire again')
    : myTurn.value ? t('Lượt của bạn','Your turn')
    : t('Lượt của ','Turn · ') + player(props.room.current)?.name)
const latestScan = (id:number) => mine.value.scans?.filter(scan => scan.target===id).at(-1)
const usingDecoy = computed(() => skill.value === 5)
const area = (cell:number) => footprint(cell,skill.value,vertical.value,props.room.blocked)
const marked = computed(() => area(selected.value))
const preview = computed(() => area(hovered.value.cell))
const message = ref('')
const canTarget = (p:Player) => act.value && p.alive && !usingDecoy.value && (defense.value === (p.id===props.me))
function failure(p:Player, cell:number, cells:number[]) {
    if (!p.alive) return t('Đã bị loại', 'Eliminated')
    if (usingDecoy.value) return ''
    if (cell < 0) return t('Chọn tọa độ','Select a cell')
    if ((skill.value===0 && cells.length!==3) || (skill.value===4 && cells.length!==5))
        return t('Vùng bắn vượt ranh giới.', 'Target area exceeds the chart.')
    if (props.room.blocked.includes(cell) || cells.some(c => props.room.blocked.includes(c)))
        return t('Khu vực bị phong tỏa.', 'Restricted area.')
    if (skill.value===2 && !fleet.value.has(cell)) return t('Chọn một ô có tàu.', 'Select a ship cell.')
    if (skill.value!==1 && skill.value!==3 && p.shots.some(s => cells.includes(s.cell)))
        return t('Ô đã bị bắn. Hãy chọn ô khác.', 'Already fired upon. Choose another cell.')
    return ''
}
const invalid = computed(() => hovered.value.cell >= 0 && !!failure(player(hovered.value.id),hovered.value.cell,preview.value))
const canFire = computed(() => act.value && (!abilityOn.value || !available.value)
    && !failure(target.value,selected.value,marked.value))
function resetAim() {
    selected.value = -1
    message.value = ''
    hovered.value = {id:-1,cell:-1}
}
function switchBoard(p:Player) {
    mobile.value = p.id
    if (p.id!==props.me && p.alive && (targetId.value!==p.id || defense.value)) {
        if (defense.value) abilityOn.value = false
        targetId.value = p.id
        resetAim()
    }
}
function toggleSkill() {
    if (!act.value || available.value) return
    abilityOn.value = !abilityOn.value
    mobile.value = target.value.id
    resetAim()
}
function rotate() {
    vertical.value = !vertical.value
    if (selected.value !== -1 && failure(target.value,selected.value,marked.value)) resetAim()
}
function aim(p:Player,cell:number) {
    if (!canTarget(p)) return
    switchBoard(p)
    const problem = failure(p,cell,area(cell))
    if (problem) {
        resetAim()
        message.value = problem
        return
    }
    selected.value = cell
    message.value = ''
    emit('sound','click')
}
function commit() {
    if (!canFire.value) return
    emit('action',{
        type: abilityOn.value ? 'ability' : 'fire', turn:props.room.turn, target:target.value.id,
        cell:selected.value, vertical:vertical.value
    })
}
watch(() => props.room.turn, () => {
    abilityOn.value = false
    resetAim()
    if (myTurn.value) mobile.value = targetId.value
})
watch(() => player(targetId.value)?.alive, alive => {
    if (!alive) {
        const old = targetId.value
        targetId.value = firstFoe()
        if (mobile.value===old) mobile.value = targetId.value
        resetAim()
    }
})
watch(finished, () => {surrender.value=false; fullLog.value=false})
function summarize(e:Entry) {
    switch(e.type) {
        case 'leave': return t('Rút lui','Withdrew')
        case 'disconnect': return t('Quá hạn kết nối lại','Reconnect expired')
        case 'timeout': return t('Hết giờ','Timed out')
    }
    const commander = player(e.id).commander
    const info = []
    if (e.type==='ability') {
        info.push(abilities[props.lang][commander])
        if (![0,4].includes(commander)) return info.join(' ')
    }
    if (e.cells.length) info.push(e.cells.map(coord).join(' '))
    if (e.sunk.length) info.push(t('Chìm ','Sank ') + e.sunk.map(id => vesselNames[props.lang][id]).join(', '))
    else if (e.hits) info.push(t('Trúng','Hit') + (e.hits>1?' ×'+e.hits:''))
    else if (e.cells.length!==e.absorbed.length) info.push(t('Trượt','Miss'))
    if (e.absorbed.length) info.push(t('Lá chắn','Shield') + ' ' + e.absorbed.map(coord).join(' '))
    return info.join(' · ')
}
</script>

<template>
    <section class="battle" :class="{trio:room.capacity===3, smooth:settings.animation}">
        <div class="operation">
            <header class="status">
                <div class="location"><MapPin :size="17"/><div>{{maps[room.map]}}
                    <small>{{tactical ? t('Chiến thuật','Tactical') : t('Tiêu chuẩn','Standard')}} · {{room.code}}</small>
                </div></div>
                <div class="ticker" :class="{mine:myTurn,urgent:seconds<=5 && !finished}">
                    <div class="clock" :style="{'--remaining':seconds*12+'deg'}"><b>{{String(seconds).padStart(2,'0')}}</b></div>
                    <div class="call"><small>{{t('Lượt','Turn')}} {{room.turn}}<template v-if="room.followUp && !myTurn"> · {{t('Bắn tiếp','Fires again')}}</template></small>
                        <div :key="room.turn" class="your-turn" aria-live="polite">{{turnLabel}}</div>
                    </div>
                </div>
                <div class="queue" :aria-label="t('Thứ tự lượt','Turn order')">
                    <template v-for="(id,idx) in room.order" :key="id">
                        <ChevronRight v-if="idx" :size="13"/>
                        <span :title="player(id).name" class="seat" :style="{'--team':color(id)}"
                             :class="{out:!player(id).alive,playing:id===room.current}">{{player(id).name}}</span>
                    </template>
                </div>
                <button class="retreat" :title="t('Rời trận','Leave match')" type="button" @click="mine.alive && !finished ? surrender=true : emit('leave')">
                    <Flag :size="17"/><span>{{t('Rời trận','Leave')}}</span>
                </button>
            </header>
            <nav class="tabs">
                <button v-for="p in boards" :key="p.id" type="button" :class="{here:mobile===p.id,out:!p.alive}" :aria-pressed="mobile===p.id" :style="{'--team':color(p.id)}" @click="switchBoard(p)">
                    <span>{{p.id===me ? t('Của bạn','Your fleet') : p.name}}</span>
                    <WifiOff v-if="!p.connected && p.alive" :size="13"/><X v-if="!p.alive" :size="13"/>
                </button>
            </nav>
            <main class="charts" :class="{shaking}">
                <article v-for="p in boards" :key="p.id" :style="{'--team':color(p.id)}"
                    class="zone" :class="{focused:p.id===mobile, targeted:p.id===target.id && act, eliminated:!p.alive}">
                    <button class="plate" type="button" @click="switchBoard(p)" :title="p.name">
                        <div class="portrait" :class="'face-'+p.commander"></div>
                        <div class="identity">
                            <div class="name">
                                <span>{{p.name}}</span>
                                <small v-if="p.id===me">{{t('Bạn','You')}}</small>
                                <Crosshair v-else-if="p.id===target.id && mine.alive" :size="16"/>
                            </div>
                            <div v-if="!p.alive" class="elimination">{{t('Đã loại','Eliminated')}} · #{{p.rank}}</div>
                            <div v-else-if="!p.connected" class="connection"><WifiOff :size="13"/>{{t('Kết nối lại','Reconnecting')}} {{reconnect(p)}}s</div>
                            <div v-else class="description"><i></i>{{commanders[p.commander]}}
                                <span v-if="tactical"><Zap :size="12"/>{{p.energy}}</span>
                            </div>
                        </div>
                        <div class="figures">
                            <b><Ship :size="15"/>{{p.remaining}} / 5</b><span><Crosshair :size="13"/>{{rate(p)}}</span>
                        </div>
                    </button>
                    <div class="chart-wrap">
                        <SeaGrid :player="p" :fleet="p.fleet" :lang="lang" :map="room.map" :settings="settings" :blocked="room.blocked"
                            :interactive="canTarget(p)" :anchor="target.id===p.id ? selected : -1"
                            :selected="target.id===p.id ? marked : []" :scanned="latestScan(p.id)?.cells"
                            :preview="hovered.id===p.id && canTarget(p) ? preview : []" :invalid="invalid"
                            :event="effect?.target===p.id ? effect : null"
                            @hover="cell => hovered={id:p.id,cell}" @pick="cell => aim(p,cell)"/>
                    </div>
                    <div v-if="latestScan(p.id)" class="sonar">
                        <Radio :size="14"/> {{t('Sonar','Sonar')}} · {{latestScan(p.id)?.count ?? t('Bị nhiễu','Jammed')}}
                        <template v-if="latestScan(p.id)?.count != null">{{t('ô tàu','ship cells')}}</template>
                    </div>
                </article>
            </main>
            <section class="command-strip">
                <template v-if="mine.alive">
                    <div v-if="tactical" class="skill-row">
                        <span class="energy"><Zap :size="15"/>{{mine.energy}}/6</span>
                        <button class="skill" :class="{charged:abilityOn}" type="button" :aria-pressed="abilityOn"
                            :disabled="!act || !!available" @click="toggleSkill">
                            <span>{{abilities[lang][admiral]}}</span>
                            <small>{{available || cost[admiral]+' ⚡'}} · {{maxUses[admiral]-mine.uses}}×</small>
                        </button>
                        <button v-if="skill===0" type="button" class="axis" @click="rotate"><RotateCw :size="17"/>{{vertical ? '↓' : '→'}}</button>
                    </div>
                    <div class="prompt" :class="{error:message}" aria-live="polite">
                        <template v-if="selected>=0 || usingDecoy">
                            <Crosshair :size="18"/><b>{{target.name}}</b>
                            <strong v-if="!usingDecoy">{{coord(selected)}}</strong>
                        </template>
                        <template v-else>{{message || instruction}}</template>
                    </div>
                    <button class="fire" type="button" :disabled="!canFire" @click="commit">
                        <Crosshair :size="21"/>{{abilityOn ? t('Kích hoạt','Activate') : t('Khai hỏa','Fire')}}
                    </button>
                </template>
                <div v-else class="watching"><Radio :size="18"/>{{instruction}}</div>
            </section>
            <button class="journal" type="button" @click="fullLog=true">
                <ScrollText :size="16"/><b>{{t('Nhật ký','Log')}}</b>
                <span v-if="latest">{{player(latest.id).name}}
                    {{latest.target && latest.id!==latest.target ? ' → '+player(latest.target).name : ''}}
                    · {{summarize(latest)}}
                </span>
                <span v-else>{{t('Bắt đầu giao tranh','Engagement started')}}</span>
                <ChevronDown :size="14"/>
            </button>
        </div>

        <div v-if="fullLog || surrender || resultsVisible" class="curtain" @click.self="fullLog=false;surrender=false">
            <section v-if="surrender" class="popup" role="dialog" aria-modal="true">
                <h2>{{t('Rút khỏi trận?','Withdraw from battle?')}}</h2>
                <p>{{t('Bạn sẽ bị loại ngay và không thể quay lại trận này.', 'You will be eliminated immediately and cannot rejoin this match.')}}</p>
                <div class="actions">
                    <button type="button" class="secondary" @click="surrender=false">{{t('Ở lại','Stay')}}</button>
                    <button type="button" class="danger" @click="emit('leave')" :disabled="busy">{{t('Rút lui','Withdraw')}}</button>
                </div>
            </section>
            <section v-else-if="fullLog" class="popup notes" role="dialog" aria-modal="true">
                <div class="note-title"><h2>{{t('Nhật ký giao tranh','Combat log')}}</h2>
                    <button type="button" @click="fullLog=false" :aria-label="t('Đóng','Close')"><X :size="21"/></button>
                </div>
                <ol>
                    <li v-for="(e,i) in [...room.log].reverse()" :key="i">
                        <b>#{{e.turn}}</b>
                        <div><span :style="{color:color(e.id)}">{{player(e.id).name}}</span>
                            <span v-if="e.target && e.target!==e.id" :style="{color:color(e.target)}"> → {{player(e.target).name}}</span>
                            <p>{{summarize(e)}}</p>
                        </div>
                    </li>
                    <li v-if="!room.log.length">{{t('Chưa có lượt bắn.', 'No shots yet.')}}</li>
                </ol>
            </section>
            <section v-else class="popup results" role="dialog" aria-modal="true" :class="{victory:mine.rank===1}">
                <Trophy v-if="mine.rank===1" class="medal" :size="43"/><Swords v-else class="medal" :size="43"/>
                <h2>{{room.phase==='ABANDONED' ? t('Trận bị hủy','Match abandoned') : mine.rank===1 ? t('Chiến thắng','Victory') : t('Thất bại','Defeat')}}</h2>
                <div class="match-info"><MapPin :size="15"/>{{maps[room.map]}}<Clock3 :size="15"/>{{room.turn}} {{t('lượt','turns')}}</div>
                <div class="ranks">
                    <div class="rank titles"><span>#</span><span>{{t('Người chơi','Player')}}</span><span>{{t('Trúng','Hits')}}</span><span>{{t('Chính xác','Accuracy')}}</span></div>
                    <div v-for="p in results" :key="p.id" class="rank" :class="{winner:p.rank===1}">
                        <b>{{p.rank ?? '—'}}</b>
                        <span class="who"><i class="portrait" :class="'face-'+p.commander"></i><strong>{{p.name}}</strong></span>
                        <span>{{p.hits}}/{{p.attempts}}</span><span>{{rate(p)}}</span>
                    </div>
                </div>
                <div class="actions">
                    <button type="button" class="secondary" :disabled="busy" @click="emit('leave')">{{t('Menu chính','Main menu')}}</button>
                    <button v-if="room.phase==='FINISHED'" type="button" class="again" :disabled="busy" @click="emit('rematch')">{{t('Chơi lại','Rematch')}}</button>
                </div>
            </section>
        </div>
    </section>
</template>

<style scoped src="./battle.css"></style>
