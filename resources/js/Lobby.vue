<script setup lang="ts">
import {computed,ref,watch,nextTick} from 'vue'
import {Check,Crown,Copy,Lock,Globe2,Signal,WifiOff,ChevronRight,Users,Send,LogOut,Info,Plus,MessageSquare,MapPin,Anchor} from 'lucide-vue-next'
import {useGame} from './store'
import {maps,commanders,abilities,cost} from './battle/targeting'
const g=useGame(),t=g.t,r=computed(()=>g.room!),me=computed(()=>g.current!),host=computed(()=>r.value.host===me.value.id)
const canStart=computed(()=>r.value.players.length===r.value.capacity&&r.value.players.every(p=>p.connected&&p.ready))
const message=ref(''),log=ref<HTMLDivElement>(),copied=ref(false)
const url=computed(()=>location.origin+'/join/'+r.value.code)
async function copy(){
 try{await navigator.clipboard.writeText(url.value);copied.value=true;setTimeout(()=>copied.value=false,2000)}
 catch{window.prompt(t('Sao chép liên kết','Copy invite link'),url.value)}
}
function send(){
 if(!message.value.trim()||g.busy)return
 void g.act({type:'chat',text:message.value.trim()});message.value=''
}
watch(()=>r.value.chat.at(-1)?.at,async()=>{await nextTick();if(log.value)log.value.scrollTop=log.value.scrollHeight},{immediate:true})
</script>
<template>
<main class="lobby">
 <div class="lobby-head">
  <div><h3><component :is="r.private?Lock:Globe2" :size="15"/> {{r.private?t('Riêng tư','Private'):t('Công khai','Public')}} &nbsp; / &nbsp; {{r.ranked?t('Xếp hạng','Ranked'):t('Đấu thường','Casual')}} &nbsp; / &nbsp; {{r.mode==='tactical'?t('Chiến thuật','Tactical'):t('Tiêu chuẩn','Standard')}}</h3>
  <h1>{{r.name}}</h1></div>
  <div class="invite"><code>{{r.code}}</code><button class="sub" @click="copy"><component :is="copied?Check:Copy" :size="17"/> {{copied?t('Đã chép','Copied'):t('Sao chép lời mời','Copy invite link')}}</button></div>
 </div>
 <div class="lobby-grid">
  <div class="deck">
    <div class="deck-title"><Users :size="19"/> {{t('Đội hình tham chiến','Combatants')}} <code>{{r.players.length}}/{{r.capacity}}</code></div>
    <div v-for="(p,i) in r.players" class="seat" :style="{'--seat':['#61e1f0','#ffb36c','#c7a9ff'][i]}">
     <div class="portrait" :class="'face-'+p.avatar"></div>
     <div class="seat-details"><strong>{{p.name}} <Crown v-if="p.id===r.host" class="gold" :size="17"/></strong>
     <span>{{commanders[p.commander]}} {{p.id===me.id?t(' · Bạn',' · You'):''}}</span></div>
     <div class="seat-state" :class="{ok:p.connected&&p.ready}">
      <span><component :is="p.connected?Signal:WifiOff" :size="15"/> {{p.connected?t('Trực tuyến','Connected'):t('Kết nối lại','Reconnecting')+' '+Math.max(0,60+(p.disconnectedAt||0)-g.now)+'s'}}</span>
      <b>{{p.ready?t('Sẵn sàng','Ready'):t('Chưa sẵn sàng','Not ready')}}</b>
     </div>
    </div>
    <button v-for="i in r.capacity-r.players.length" class="empty-seat" @click="copy"><Plus/>{{t('Chờ người chơi · Mời bạn','Waiting for a player · Invite')}}</button>
    <div class="deck-title mt-5"><MessageSquare :size="17"/> {{t('Kênh liên lạc','Room chat')}}</div>
    <div class="messages" ref="log"><span v-if="!r.chat.length">{{t('Chưa có tin nhắn.','No messages yet.')}}</span><p v-for="msg of r.chat"><b>{{r.players.find(p=>p.id===msg.id)?.name||t('Đã rời','Left')}} </b> {{msg.text}}</p></div>
    <form class="compose" @submit.prevent="send"><input v-model="message" maxlength="240" :placeholder="t('Gửi tin nhắn…','Message your room…')"/><button :disabled="!message.trim()||g.busy" :aria-label="t('Gửi','Send')"><Send :size="19"/></button></form>
  </div>
  <div class="deck orders">
    <div class="deck-title"><MapPin :size="17"/> {{t('Vùng biển','Combat zone')}}</div>
    <div :class="['map-preview','region-'+r.map]"><strong>{{maps[r.map]}}</strong><code>{{r.capacity===2?'1 VS 1':'1 VS 1 VS 1'}}</code></div>
    <select v-if="host" :value="r.map" :disabled="g.busy" @change="g.act({type:'map',map:Number(($event.target as HTMLSelectElement).value)})"><option v-for="(m,i) in maps" :value="i">{{m}}</option></select>
    <p v-if="host" class="muted">{{t('Đổi bản đồ sẽ đặt lại đội hình của mọi người.','Changing maps resets all deployments.')}}</p>
    <div class="deck-title mt-4">{{t('Chỉ huy của bạn','Your commander')}}<button @click="g.panel='fleet'" :aria-label="t('Thông tin chỉ huy','Commander info')"><Info :size="18"/></button></div>
    <div class="portraits"><button v-for="(c,i) in commanders" :class="['portrait','face-'+i,{selected:me.commander===i}]" :aria-label="c" :title="c" :disabled="g.busy" @click="g.act({type:'commander',commander:i})"></button></div>
    <button class="commander-info" @click="g.panel='fleet'"><strong>{{commanders[me.commander]}}</strong> <ChevronRight :size="16"/><small>{{r.mode==='tactical'?abilities[g.settings.lang][me.commander]+' · '+cost[me.commander]+' ⚡':t('Không dùng kỹ năng ở luật Tiêu chuẩn.','Abilities disabled under Standard rules.')}}</small></button>
    <div class="deploy">
      <button v-if="!me.ready" class="cta" @click="g.placing=true"><Anchor/> {{t('Bố trí hạm đội','Deploy fleet')}} <ChevronRight/></button>
      <button v-else class="sub" :disabled="g.busy" @click="g.act({type:'unready'})">{{t('Hủy sẵn sàng','Unready')}}</button>
      <button v-if="host" class="cta start" :disabled="g.busy||!canStart" @click="g.act({type:'start'})">{{t('Bắt đầu trận đấu','Start battle')}}</button>
      <span v-else-if="me.ready" class="muted">{{t('Đang chờ chủ phòng bắt đầu…','Waiting for the host to start…')}}</span>
    </div>
  </div>
 </div>
 <button class="exit" @click="g.act({type:'leave'})"><LogOut :size="17"/> {{t('Rời phòng','Leave room')}}</button>
</main>
</template>
