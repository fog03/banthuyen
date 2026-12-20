import {defineStore} from 'pinia'
import {ref,reactive,computed,watch} from 'vue'
import Pusher from 'pusher-js'
import type {Room} from './battle/types'
import {audio,type Settings} from './audio'

export interface User {id:number,name:string,avatar:number,guest:boolean,level:number,xp:number,wins:number,losses:number,streak:number,elo:number,achievements:string[],settings:Partial<Settings>}
interface Snapshot {room:Room|null,version:number,now:number}
const key='naval.token'
const last='naval.room'
const nonce=()=>Array.from(crypto.getRandomValues(new Uint32Array(4)),n=>n.toString(16)).join('-')
export const useGame=defineStore('game',()=>{
  const room=ref<Room|null>(null),user=ref<User>(),busy=ref(false),panel=ref(''),toast=ref(''),placing=ref(false)
  const settings=reactive<Settings>({lang:'vi',graphics:true,animation:!matchMedia('(prefers-reduced-motion: reduce)').matches,shake:true,music:30,ambience:38,effects:65,mute:false,...JSON.parse(localStorage.getItem('naval.settings')||'{}')})
  const t=(vi:string,en:string)=>settings.lang==='vi'?vi:en
  const now=ref(Math.floor(Date.now()/1000)),linked=ref(false),apiUp=ref(false)
  const current=computed(()=>room.value?.players.find(p=>p.id===user.value?.id))
  const online=computed(()=>apiUp.value&&linked.value)
  let token=localStorage.getItem(key)||'',ver=0,offset=0,ws:Pusher|undefined,saving=0,lastToast=0,active='',checking=false,connecting=false
  const notify=(msg:string)=>{toast.value=msg;clearTimeout(lastToast);lastToast=window.setTimeout(()=>toast.value='',3900)}
  const errors:Record<string,[string,string]>={
    room_full:['Phòng đã đủ người.','Room full.'],room_closed:['Phòng đã đóng hoặc trận đã bắt đầu.','Closed room or match in progress.'],
    not_member:['Bạn không còn trong phòng.','You are no longer in this room.'],already_joined:['Bạn đang ở một phòng khác.','You are already in a room.'],
    stale_turn:['Lượt chơi đã thay đổi.','The turn changed.'],wrong_turn:['Chưa đến lượt bạn.','Wait for your turn.'],already_shot:['Ô đã được bắn.','Cell already resolved.'],
    chat_limited:['Hãy đợi một giây để nhắn tiếp.','Wait a second before sending.'],not_ready:['Chưa đủ người sẵn sàng.','Waiting for all players.'],
    cooldown:['Kỹ năng đang hồi.','Ability cooling down.'],energy:['Không đủ năng lượng.','Not enough energy.'],invalid_target:['Mục tiêu không hợp lệ.','Invalid target.'],
    fleet_overlap:['Tàu bị chồng lên nhau.','Ships overlap.'],out_of_bounds:['Ngoài chiến trường.','Out of bounds.'],blocked_cell:['Ô bị phong tỏa.','Blocked cell.'],
    ship_required:['Chọn một ô tàu nguyên vẹn.','Select an intact ship cell.'],lost:['Đang chờ kết nối máy chủ…','Waiting for the server…']
  }
  function report(e:unknown){
    const error=e as Error
    notify(errors[error.message]?t(...errors[error.message]):error.message||t('Không thể thực hiện thao tác.','Action unavailable.'))
  }
  async function api(path:string,data?:unknown,keepalive=false){
    let response:Response
    try {
      response=await fetch('/api/'+path,{method:data===undefined?'GET':'POST',headers:{'Content-Type':'application/json',Accept:'application/json',Authorization:'Bearer '+token},body:JSON.stringify(data),cache:'no-store',keepalive,signal:AbortSignal.timeout(9000)})
      apiUp.value=true
    } catch{apiUp.value=false;throw Error('lost')}
    const result=await response.json().catch(()=>({}))
    if(!response.ok){
      if(response.status===401){token='';localStorage.removeItem(key);user.value=undefined;reset();throw Error(t('Phiên đăng nhập đã hết hạn.','Session expired.'))}
      if(response.status===404) throw Error(t('Không tìm thấy mã phòng.','Room not found.'))
      if(response.status===429)throw Error(t('Quá nhiều yêu cầu. Vui lòng thử lại sau.','Too many requests. Try later.'))
      throw Error(result.error||result.message||t('Máy chủ gặp lỗi.','Server error.'))
    }
    return result
  }
  function reset(){
    if(active)ws?.unsubscribe('private-fleet.'+active)
    active='';room.value=null;ver=0;placing.value=false;panel.value='';localStorage.removeItem(last)
    if(location.pathname!=='/')history.replaceState(history.state,'','/')
    audio.map=0
  }
  function apply(snapshot:Snapshot){
    const r=snapshot.room
    if(!r||r.code!==active||ver>snapshot.version)return
    offset=snapshot.now*1000-Date.now();now.value=snapshot.now
    if(room.value && ver===snapshot.version)return
    const prior=room.value?.phase
    ver=snapshot.version;room.value=r;audio.map=r.map
    if(r.phase!=='LOBBY')placing.value=false
    if(prior!==r.phase){
      panel.value=''
      if(r.phase==='FINISHED'||r.phase==='ABANDONED') void refreshUser()
      if(r.phase==='IN_PROGRESS'&&prior)audio.play('horn')
    }
    if(r.phase==='LOBBY'&&r.players.length===r.capacity&&r.players.every(p=>p.ready)&&r.host===user.value?.id)audio.play('turn')
  }
  function subscribe(){
    if(!ws||!active)return
    const channel=ws.subscribe('private-fleet.'+active)
    channel.bind('changed',({version}:{version:number})=>{if(version>ver)void sync(false)})
    channel.bind('pusher:subscription_succeeded',()=>void sync(true))
  }
  function enter(s:Snapshot){
    if(!s.room)return
    reset();active=s.room.code;localStorage.setItem(last,active);apply(s);subscribe()
  }
  async function sync(ping:boolean){
    const code=active
    if(!code||!user.value)return
    try {
      const result=await (ping?api('rooms/'+code+'/actions',{type:'ping'}):api('rooms/'+code))
      if(active===code)apply(result)
    } catch(e){if(active===code && (e as Error).message==='not_member'){reset();report(e)}}
  }
  async function run(fn:()=>Promise<void>){
    if(busy.value)return
    busy.value=true
    try{await fn()}catch(e){report(e);if((e as Error).message==='already_joined')await resume()}finally{busy.value=false}
  }
  async function identity(path:string,data:unknown){
    const result=await api(path,data)
    if(result.token){token=result.token;localStorage.setItem(key,token)}
    user.value=result.user;Object.assign(settings,result.user.settings)
    if(path==='login')await resume()
  }
  async function refreshUser(){
    try{if(token)user.value=(await api('me')).user}catch{}
  }
  async function logout(){
    await api('logout',{});localStorage.removeItem(key);token='';user.value=undefined;reset()
    await identity('guest',{})
  }
  async function open(path:string,body:unknown={}){
    await run(async()=>{
      if(!user.value)await identity('guest',{})
      const result=await api(path,body)
      enter(result)
    })
  }
  async function act(data:{type:string,[key:string]:unknown}){
    await run(async()=>{
      if(!active)return
      const result=await api('rooms/'+active+'/actions',{...data,nonce:nonce()})
      if(data.type==='leave'){reset();await refreshUser();return}
      apply(result)
      if(data.type==='ready')placing.value=false
    })
  }
  async function resume(){
    const code=localStorage.getItem(last)
    let state=await api('current')
    if(!state.room&&code){
      try{state=await api('rooms/'+code+'/actions',{type:'ping'})}catch{localStorage.removeItem(last)}
    }
    if(state.room)enter(state)
  }
  async function connect(){
    if(connecting)return
    connecting=true
    try{
      const signal=await api('signal')
      if(!ws){
        ws=new Pusher(signal.key,{cluster:'mt1',wsHost:location.hostname,wsPort:signal.port,wssPort:signal.port,forceTLS:location.protocol==='https:',enabledTransports:['ws','wss'],disableStats:true,
          channelAuthorization:{transport:'ajax',endpoint:'/api/subscribe',headersProvider:()=>({Authorization:'Bearer '+token, Accept:'application/json'})}})
        ws.connection.bind('state_change',({current}:{current:string})=>{linked.value=current==='connected'})
      }
      if(!user.value&&!busy.value){
        if(token){await refreshUser();if(user.value)Object.assign(settings,(user.value as User).settings)}
        if(!token)await identity('guest',{})
        if(user.value)await resume()
      }
    }catch(e){report(e)}finally{connecting=false}
  }
  function boot(){
    void connect()
    window.addEventListener('pointerdown',()=>audio.unlock(settings))
    window.addEventListener('online',()=>{ws?.connect();if(active)void sync(true);else void connect()})
    window.addEventListener('pagehide',()=>{if(active&&room.value?.phase!=='FINISHED')void api('rooms/'+active+'/actions',{type:'disconnect'},true).catch(()=>{})})
    window.addEventListener('pageshow',()=>{if(active)void sync(true)})
    window.addEventListener('storage',e=>{
      if(e.key===key&&e.newValue!==token) location.reload()
    })
    document.addEventListener('visibilitychange',()=>{if(!document.hidden&&active)void sync(true)})
    setInterval(()=>{now.value=Math.floor((Date.now()+offset)/1000)},250)
    setInterval(async()=>{
      if(checking)return
      checking=true
      try{
        if(active && ['LOBBY','IN_PROGRESS'].includes(room.value?.phase||''))await sync(true)
        else if(!apiUp.value||!user.value)await connect()
      }finally{checking=false}
    },5000)
    watch(()=>now.value,()=>{if(room.value?.phase==='IN_PROGRESS'&&now.value===room.value.deadline)void sync(true)})
  }
  watch(settings,()=>{
    localStorage.setItem('naval.settings',JSON.stringify(settings));audio.update(settings);document.documentElement.lang=settings.lang
    clearTimeout(saving)
    if(user.value)saving=window.setTimeout(()=>void api('settings',{settings}).catch(report),500)
  })
  return {user,room,busy,placing,panel,toast,settings,t,notify,api,act,open,boot,now,current,online,run,identity,logout,report,reset,refreshUser}
})
