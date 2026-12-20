<script setup lang="ts">
import {computed,defineAsyncComponent,onMounted,ref} from 'vue'
import {useRoute,useRouter} from 'vue-router'
import {Anchor,ChevronDown,ChevronsRight,Crosshair,Expand,History,BookOpen,LogIn,Plus,Settings,Signal,Trophy,Volume2,VolumeX,WifiOff,Shrink,Star,Ship,Radio,ArrowRight} from 'lucide-vue-next'
import {audio} from './audio'
import {useGame} from './store'
import Menus from './Menus.vue'
import Lobby from './Lobby.vue'
const Battle=defineAsyncComponent(()=>import('./battle/Battle.vue'))
const Placement=defineAsyncComponent(()=>import('./battle/Placement.vue'))
const g=useGame(),t=g.t,route=useRoute(),router=useRouter()
const full=ref(false), documentCanFullscreen=document.fullscreenEnabled
const pct=computed(()=>{const w=g.user?.wins||0;return Math.round(100*w/(w+(g.user?.losses||0)||1))})
const controls=computed(()=>[
  [Plus,t('Tạo phòng','Create room'),'create'],[LogIn,t('Tham gia phòng','Join room'),'join'],
  [Ship,t('Chỉ huy & Hạm đội','Commanders & Fleet'),'fleet'],[Trophy,t('Bảng xếp hạng','Leaderboard'),'ranks'],
  [History,t('Lịch sử trận đấu','Match history'),'history'],[BookOpen,t('Hướng dẫn','Field manual'),'help']
] as const)
const mode=computed(()=>g.room?.phase==='LOBBY'?(g.placing?t('Bố trí hạm đội','Deploy fleet'):t('Phòng chờ','Lobby')):t('Chiến trường','Battle station'))
const view=computed(()=>({room:g.room!,me:g.user!.id,lang:g.settings.lang,settings:g.settings,now:g.now,busy:g.busy}))
function screen(){
 if(document.fullscreenElement)document.exitFullscreen()
 else document.documentElement.requestFullscreen().catch(()=>g.notify(t('Thiết bị không hỗ trợ toàn màn hình.','Fullscreen unavailable.')))
}
function show(name:string){audio.play('click');g.panel=name}
onMounted(()=>{
 const code=route.params.code?.toString()
 if(code) {g.panel='join'; void router.replace('/')}
 g.boot()
 document.addEventListener('fullscreenchange',()=>full.value=!!document.fullscreenElement)
 window.addEventListener('keydown',e=>{if(e.key==='Escape')g.panel=''})
})
const invite=String(route.params.code||'')
</script>
<template>
<div class="game" :class="{'no-motion':!g.settings.animation,playing:g.room}">
  <div class="scenery" aria-hidden="true"><div class="ocean"></div><div class="glow"></div><div class="mist"></div></div>
  <header class="mast" :class="{compact:g.room}">
    <button v-if="!g.room" class="profile" @click="show('profile')" :aria-label="t('Hồ sơ cá nhân','Profile')">
      <span class="avatar-wrap"><span class="portrait" :class="'face-'+(g.user?.avatar||0)"></span></span>
      <span class="mast-identity"><strong>{{g.user?.name||t('Đô đốc','Admiral')}} <ChevronDown :size="15"/></strong>
       <span class="progress"><b>{{t('Cấp','Lv.')}} {{g.user?.level||1}}</b><span>{{(g.user?.xp||0)%500}} / 500 XP</span></span>
       <i><i :style="{width:((g.user?.xp||0)%500)/5+'%'}"></i></i>
      </span>
      <span class="win"><b>{{pct}}%</b>{{t('Tỷ lệ thắng','Win rate')}}</span>
    </button>
    <div v-else class="roombrand"><Anchor/> <strong>NAVAL FRONT</strong><span>{{mode}}</span><code>{{g.room.code}}</code></div>
    <nav class="mast-tools">
      <span class="mast-status" :class="{lost:!g.online}"><component :is="g.online?Signal:WifiOff" :size="18"/><span>{{g.online?t('Trực tuyến','Online'):t('Đang kết nối','Connecting')}}</span></span>
      <button class="lang" @click="g.settings.lang=g.settings.lang==='vi'?'en':'vi'" :title="t('Đổi ngôn ngữ','Switch language')">{{g.settings.lang.toUpperCase()}}</button>
      <button @click="g.settings.mute=!g.settings.mute" :aria-label="t('Âm thanh','Sound')"><component :is="g.settings.mute?VolumeX:Volume2"/></button>
      <button v-if="!!documentCanFullscreen" class="screen" @click="screen" :aria-label="t('Toàn màn hình','Fullscreen')"><component :is="full?Shrink:Expand"/></button>
      <button @click="show('settings')" :aria-label="t('Cài đặt','Settings')"><Settings/></button>
    </nav>
  </header>
  <template v-if="!g.room">
    <main class="home">
      <div class="wordmark">
        <h1>NAVAL FRONT</h1>
        <div class="subtitle"><i></i><Star/> Tactical Sea Warfare <Star/><i></i></div>
      </div>
      <div class="main-actions">
        <button class="play" @click="show('quick')">
          <Crosshair stroke-width="2.4"/><span>{{t('Chơi ngay','Play now')}}</span><ChevronsRight :stroke-width="2.5"/>
        </button>
        <button v-for="[icon,label,id] of controls" :key="id" class="row-action" @click="show(id)">
          <component :is="icon" :stroke-width="1.75"/><span>{{label}}</span><ArrowRight class="row-arrow" :size="19"/>
        </button>
      </div>
    </main>
    <div class="mast-scope" aria-hidden="true">
      <div class="ring"><div class="sweep"></div><span>N</span><b></b><i></i><em></em></div>
      <div class="radar-label">16°03′N &nbsp; 108°13′E</div>
    </div>
    <footer class="foot"><span><Radio :size="15"/> NAVAL FRONT <b>//</b> V.1.0.0</span><i></i><span>{{t('Hạm đội Thái Bình Dương','Pacific Fleet')}} <b>///</b></span></footer>
  </template>
  <template v-else-if="g.user && g.current">
    <Battle v-if="g.room.phase!=='LOBBY'" v-bind="view" @action="g.act" @sound="audio.play" @leave="g.act({type:'leave'})" @rematch="g.open('rooms/'+g.room!.code+'/rematch')"/>
    <Placement v-else-if="g.placing" v-bind="view" @action="g.act" @sound="audio.play" @back="g.placing=false"/>
    <Lobby v-else/>
    <div class="disconnected" v-if="!g.online"><WifiOff :size="16"/> {{t('Đang kết nối lại…','Reconnecting…')}}</div>
  </template>
  <Menus v-if="g.panel" :invite="invite"/>
  <div class="toast" v-if="g.toast" role="status" @click="g.toast=''">{{g.toast}}</div>
</div>
</template>
