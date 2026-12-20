<script setup lang="ts">
import {computed,reactive,ref,watch,onBeforeUnmount} from 'vue'
import {X,RotateCw,ChevronRight,Users,Medal,ArrowRight,Trophy,Check,Lock,Radio,Globe2,LogOut} from 'lucide-vue-next'
import {useGame} from './store'
import {commanders,abilities,cost,cooldown,maxUses,maps,shipLengths,vesselNames} from './battle/targeting'
import Vessel from './battle/Vessel.vue'
import './panels.css'
const props=defineProps<{invite:string}>()
const g=useGame(),t=g.t
const title=computed<Record<string,string>>(()=>({
 quick:t('Ghép trận nhanh','Quick match'),create:t('Tạo phòng','Create room'),join:t('Tham gia phòng','Join room'),profile:t('Hồ sơ cá nhân','Profile'),
 login:t('Đăng nhập','Sign in'),register:t('Tạo tài khoản','Register'),fleet:t('Chỉ huy & Hạm đội','Commanders & fleet'),ranks:t('Bảng xếp hạng','Leaderboard'),
 history:t('Lịch sử trận đấu','Match history'),settings:t('Cài đặt','Settings'),help:t('Hướng dẫn','Field manual')
}))
const form=reactive({capacity:2,mode:'standard',ranked:false,private:false,map:0,name:''})
const profile=reactive({name:g.user?.name||'',avatar:g.user?.avatar||0,email:'',password:''})
const leader=ref(g.current?.commander??0)
const code=ref(props.invite),rows=ref<any[]>([]),loading=ref(false),page=ref(1)
const volumes=['music','ambience','effects'] as const
const toggle=['graphics','animation','shake','mute'] as const
const labels=computed(()=>({graphics:t('Mô hình tàu 3D','3D ship models'),animation:t('Hiệu ứng chuyển động','Animations'),shake:t('Rung camera','Camera shake'),mute:t('Tắt âm thanh','Mute all'),music:t('Nhạc nền','Music'),ambience:t('Môi trường','Ambience'),effects:t('Hiệu ứng','Effects')}))
const achievements=computed(()=>({first_battle:t('Ra khơi','First sortie'),first_win:t('Chiến thắng đầu tiên','First victory'),survivor:t('Sống sót cuối cùng','Last standing'),streak_3:t('Ba trận toàn thắng','Three wins in a row'),veteran:t('Mười trận trên biển','Ten battles')}))
const guides=computed(()=>[
 [t('Lập đội hình','Assemble'),t('Tạo phòng 2 hoặc 3 người, gửi mã hay liên kết cho bạn bè. Ghép nhanh sẽ tìm một phòng công khai phù hợp hoặc mở phòng chờ người thật.','Create a room for two or three and share its code or link. Quick match finds a compatible public room or opens one for other players.')],
 [t('Bố trí hạm đội','Deployment'),t('Đặt năm tàu lên lưới 10×10. Kéo để di chuyển, chạm để xoay hoặc xếp ngẫu nhiên. Tránh chồng tàu và ô bị phong tỏa. Xác nhận sẵn sàng để chủ phòng có thể bắt đầu.','Place five ships on the 10×10 grid. Drag to move, tap to rotate or shuffle. Avoid overlap and blocked cells. Confirm readiness so the host can start.')],
 [t('Khai hỏa','Fire'),t('Thứ tự được bốc ngẫu nhiên. Chọn đối thủ, chọn ô rồi khai hỏa. Mỗi lần bắn trúng, kể cả đánh chìm tàu, bạn có thêm 30 giây để bắn tiếp. Trượt, bị chặn hoàn toàn hoặc hết giờ thì chuyển lượt.','Play order is random. Choose an opponent, select a cell and fire. Every hit, including sinking a ship, gives you a fresh 30 seconds to fire again. A miss, fully blocked shot or timeout passes play.')],
 [t('Tác chiến','Tactics'),t('Bắn thường nhắm một ô. Trong luật Chiến thuật, bạn có thể dùng kỹ năng thay cho phát bắn. Loạt đạn trúng ít nhất một ô cho một lần bắn tiếp. Bạn có 2 năng lượng ban đầu và nhận thêm 1 khi lượt quay lại, tối đa 6. Bắn tiếp không tăng năng lượng hay giảm hồi chiêu.','A regular shot targets one cell. Tactical mode also allows an ability instead. A salvo that hits at least one cell earns one follow-up. Start with 2 energy and gain 1 when play returns to you, up to 6. Follow-ups do not restore energy or reduce cooldowns.')],
 [t('Sống sót','Survival'),t('Tàu chìm khi tất cả ô bị trúng. Mất cả hạm đội sẽ bị loại nhưng vẫn được quan sát. Người cuối cùng còn tàu chiến thắng. Sau khi máy chủ phát hiện mất kết nối, bạn có 60 giây để trở lại.','Ships sink when all their cells are hit. Lose your fleet and you may spectate. The last surviving fleet wins. After the server detects a disconnect, you have 60 seconds to return.')],
])
const bios=computed(()=>[
 [t('Hỏa lực','Offense'),t('Từng chỉ huy đội hộ tống Bắc Hải. Bắn ba ô thẳng hàng, hiệu quả khi đã biết hướng tàu. Cần ba ô chưa bắn liền nhau.','Former North Sea escort captain. Strikes three in a line, strongest along a known heading. Requires three consecutive fresh cells.')],
 [t('Trinh sát','Reconnaissance'),t('Chuyên gia thủy âm vùng cực. Đếm ô tàu trong vùng 3×3, không cho biết vị trí. Có thể bị đánh lừa hoặc gây nhiễu.','Polar sonar specialist. Counts ship cells in a 3×3 area without locating them. Vulnerable to decoys and jamming.')],
 [t('Phòng thủ','Defense'),t('Cựu chỉ huy đoàn cứu hộ. Che một ô tàu nguyên vẹn, đỡ được một phát bắn. Chỉ duy trì một lá chắn.','Former rescue fleet chief. Shields an intact segment against one hit. Only one shield at a time.')],
 [t('Kiểm soát','Control'),t('Sĩ quan tác chiến điện tử. Chặn quét trong vùng 3×3 đến lượt kế tiếp của mình. Không ngăn được hỏa lực.','Electronic warfare officer. Blocks scans over a 3×3 area until your next turn. Cannot stop gunfire.')],
 [t('Pháo kích','Heavy fire'),t('Pháo thủ kỳ cựu của hạm đội viễn chinh. Bắn năm ô hình chữ thập. Uy lực mạnh, tốn toàn bộ thanh năng lượng.','Expeditionary fleet gunner. Hits a five-cell cross for broad damage at the cost of a full energy reserve.')],
 [t('Phản gián','Counterintelligence'),t('Chuyên viên tín hiệu dưới biển. Đánh lạc hướng lần quét thành công tiếp theo. Ít tốn năng lượng nhưng vô dụng nếu địch không quét.','Subsea signals officer. Misleads the next successful scan for little energy. Ineffective against rivals who never scan.')]
])
const close=()=>g.panel=''
async function load(silent=false){
 const panel=g.panel
 const path=panel==='join'?'rooms':panel==='ranks'?'rankings':panel==='history'?'history':''
 if(!path)return
 if(!silent)loading.value=true
 try{const res=await g.api(path+(path==='history'?'?page='+page.value:''));if(panel===g.panel)rows.value=res[path]}
 catch(e){if(!silent)g.report(e)}
 finally{loading.value=false}
}
let refresh=0
watch(()=>g.panel,()=>{
 clearInterval(refresh);rows.value=[];page.value=1;void load()
 if(g.panel==='join')refresh=window.setInterval(()=>load(true),5000)
},{immediate:true})
onBeforeUnmount(()=>clearInterval(refresh))
watch(()=>g.user,(u)=>{if(u&&!profile.name){profile.name=u.name;profile.avatar=u.avatar}})
function submitRoom(){
 if(g.panel==='quick')void g.open('quick',{mode:form.mode,capacity:form.capacity,ranked:form.ranked})
 else void g.open('rooms',{...form,name:form.name.trim()||(t('Hạm đội ','Fleet ')+(g.user?.name||'Naval Front'))})
}
const join=(value:string)=>g.open('rooms/'+encodeURIComponent(value.toUpperCase())+'/join')
function account(){
 const {name,avatar,email,password}=profile
 void g.run(async()=>{await g.identity(g.panel,g.panel==='login'?{email,password}:g.panel==='profile'?{name,avatar}:{name,avatar,email,password});close()})
}
</script>
<template>
<div class="overlay" @click.self="close">
<section class="panel" :class="{wide:['fleet','history','join','ranks'].includes(g.panel)}" role="dialog" aria-modal="true" :aria-label="title[g.panel]">
 <div class="panel-top"><h2>{{title[g.panel]}}</h2><button @click="close" :aria-label="t('Đóng','Close')"><X/></button></div>
 <div class="panel-body">
 <form v-if="['quick','create'].includes(g.panel)" @submit.prevent="submitRoom" class="stacked">
  <label v-if="g.panel==='create'">{{t('Tên phòng','Room name')}}<input v-model="form.name" maxlength="50" :placeholder="t('Hạm đội ','Fleet ')+(g.user?.name||'Naval Front')"/></label>
  <div><h3>{{t('Số người chơi','Players')}}</h3><div class="choices"><button type="button" v-for="n in [2,3]" :class="{chosen:form.capacity===n}" @click="form.capacity=n"><Users :size="18"/> {{n===2?'1 VS 1':'1 VS 1 VS 1'}}</button></div></div>
  <div><h3>{{t('Luật giao chiến','Rules of engagement')}}</h3><div class="choices">
   <button type="button" :class="{chosen:form.mode==='standard'}" @click="form.mode='standard'">{{t('Tiêu chuẩn','Standard')}}</button>
   <button type="button" :class="{chosen:form.mode==='tactical'}" @click="form.mode='tactical'">{{t('Chiến thuật','Tactical')}}</button>
  </div><p class="muted mt-2">{{form.mode==='standard'?t('Bắn trúng được bắn tiếp. Bắn trượt thì đổi lượt.','Hit to fire again. A miss passes play.'):t('Bắn hoặc dùng kỹ năng. Gây sát thương được bắn tiếp.','Fire or use an ability. Deal damage to fire again.')}}</p></div>
  <div class="choices"><button type="button" :class="{chosen:!form.ranked}" @click="form.ranked=false">{{t('Đấu thường','Casual')}}</button><button type="button" :class="{chosen:form.ranked}" @click="form.ranked=true"><Trophy :size="16"/> {{t('Xếp hạng','Ranked')}}</button></div>
  <template v-if="g.panel==='create'">
   <div class="choices"><button type="button" :class="{chosen:!form.private}" @click="form.private=false"><Globe2 :size="16"/> {{t('Công khai','Public')}}</button><button type="button" :class="{chosen:form.private}" @click="form.private=true"><Lock :size="16"/> {{t('Riêng tư','Private')}}</button></div>
   <label>{{t('Bản đồ','Map')}}<select v-model.number="form.map"><option v-for="(map,i) of maps" :value="i">{{map}}</option></select></label>
  </template>
  <p v-else class="muted">{{t('Nếu chưa có phòng phù hợp, bạn sẽ là chủ phòng công khai mới.','If no room matches, you’ll host a new public room.')}}</p>
  <button class="cta" :disabled="g.busy||!g.user">{{g.panel==='quick'?t('Tìm trận','Find match'):t('Tạo phòng','Create room')}} <ArrowRight/></button>
 </form>
 <template v-if="g.panel==='join'">
  <form class="code-row" @submit.prevent="join(code.trim())"><input v-model="code" autocomplete="off" required pattern="[a-zA-Z0-9]{6}" maxlength="6" :placeholder="t('Nhập mã phòng 6 ký tự','Enter 6-character code')"><button class="cta" :disabled="g.busy||!g.user">{{t('Vào phòng','Join')}}<ChevronRight/></button></form>
  <h3 class="subhead">{{t('Phòng công khai','Public rooms')}} <button @click="load()"><RotateCw :size="17"/></button></h3>
  <button class="list-row" v-for="r in rows" @click="join(r.code)" :disabled="g.busy"><span><b>{{r.name}}</b><small>{{maps[r.map]}} · {{r.mode==='standard'?t('Tiêu chuẩn','Standard'):t('Chiến thuật','Tactical')}} {{r.ranked?'· ELO':''}}</small></span><span>{{r.count}} / {{r.capacity}} <Users :size="16"/></span><ChevronRight/></button>
  <div class="empty" v-if="!rows.length"><Radio/><p>{{loading?t('Đang tìm phòng…','Searching…'):t('Chưa có phòng công khai còn chỗ.','No public rooms with open slots.')}}</p><button class="sub" @click="g.panel='create'">{{t('Tạo phòng','Create room')}}</button></div>
 </template>
 <template v-if="g.panel==='settings'">
  <div class="choices mb-4"><button :class="{chosen:g.settings.lang==='vi'}" @click="g.settings.lang='vi'">Tiếng Việt</button><button :class="{chosen:g.settings.lang==='en'}" @click="g.settings.lang='en'">English</button></div>
  <label v-for="k in toggle" class="switch-row">{{labels[k]}} <input type="checkbox" v-model="g.settings[k]"></label>
  <label v-for="k in volumes" class="switch-row">{{labels[k]}} <input type="range" min="0" max="100" v-model.number="g.settings[k]"><code>{{g.settings[k]}}</code></label>
  <button class="cta mt-5" @click="close">{{t('Hoàn tất','Done')}} <Check/></button>
 </template>
 <form v-if="['profile','login','register'].includes(g.panel)" @submit.prevent="account" class="stacked">
  <template v-if="g.panel!=='login'">
    <div class="portraits"><button type="button" v-for="(c,i) in commanders" :class="['portrait','face-'+i,{selected:profile.avatar===i}]" :aria-label="c" @click="profile.avatar=i"></button></div>
    <label>{{t('Tên hiển thị','Display name')}}<input v-model.trim="profile.name" maxlength="20" required autocomplete="nickname"></label>
  </template>
  <template v-if="g.panel==='profile'&&g.user">
    <div class="metrics"><span v-for="(v,k) in {[t('Trận','Matches')]:g.user.wins+g.user.losses,[t('Thắng','Wins')]:g.user.wins,[t('Thua','Losses')]:g.user.losses,[t('Chuỗi thắng','Streak')]:g.user.streak,ELO:g.user.elo}"><b>{{v}}</b>{{k}}</span></div>
    <div><h3>{{t('Thành tựu','Achievements')}}</h3><div class="awards"><span v-for="(a,k) in achievements" :class="{earned:g.user.achievements.includes(k)}"><Medal :size="16"/> {{a}}</span></div></div>
    <button class="cta" :disabled="g.busy">{{t('Lưu hồ sơ','Save profile')}}</button>
    <div v-if="g.user.guest" class="choices"><button type="button" @click="g.panel='login'">{{t('Đăng nhập','Sign in')}}</button><button type="button" @click="g.panel='register'">{{t('Đăng ký','Register')}}</button></div>
    <button v-else type="button" class="sub" @click="g.run(g.logout)"><LogOut :size="17"/> {{t('Đăng xuất','Log out')}}</button>
  </template>
  <template v-else-if="g.panel!=='profile'">
    <label>Email<input type="email" required v-model.trim="profile.email" autocomplete="email"/></label>
    <label>{{t('Mật khẩu','Password')}}<input type="password" :autocomplete="g.panel==='login'?'current-password':'new-password'" required minlength="8" maxlength="72" v-model="profile.password" :placeholder="t('Tối thiểu 8 ký tự','8 characters minimum')"/></label>
    <button class="cta" :disabled="g.busy">{{title[g.panel]}}</button><button type="button" class="sub" @click="g.panel='profile'">{{t('Quay lại','Back')}}</button>
  </template>
 </form>
 <template v-if="g.panel==='fleet'">
  <div class="portraits"><button v-for="(c,i) in commanders" :class="['portrait','face-'+i,{selected:leader===i}]" :aria-label="c" @click="leader=i"></button></div>
  <div class="brief"><h2>{{commanders[leader]}} <small>{{bios[leader][0]}}</small></h2><p>{{bios[leader][1]}}</p>
  <b>{{abilities[g.settings.lang][leader]}}</b><p>{{cost[leader]}} {{t('năng lượng','energy')}} · {{t('Hồi sau','Cooldown')}} {{cooldown[leader]}} {{t('lượt','turns')}} · {{maxUses[leader]}} {{t('lần mỗi trận','uses per battle')}}</p></div>
  <button v-if="g.room" class="cta" @click="g.act({type:'commander',commander:leader});close()">{{t('Chọn chỉ huy','Select commander')}}</button>
  <h3 class="subhead">{{t('Biên chế hạm đội','Fleet complement')}}<small>17 / 100</small></h3>
  <div class="list-row" v-for="(n,i) in shipLengths"><span>{{vesselNames[g.settings.lang][i]}}</span><div class="sample" :style="{width:n*24+'px'}"><Vessel :index="i" :render3d="g.settings.graphics"/></div><code>{{n}} {{t('ô','cells')}}</code></div>
 </template>
 <template v-if="g.panel==='ranks'||g.panel==='history'">
  <div v-if="!rows.length" class="empty"><Trophy/><p>{{loading?t('Đang tải…','Loading…'):g.panel==='ranks'?t('Chưa có kết quả đấu xếp hạng.','No ranked results yet.'):t('Chưa có trận đã hoàn thành.','No completed matches yet.')}}</p></div>
  <template v-if="g.panel==='ranks'"><div v-for="(r,i) in rows" class="list-row"><code>#{{i+1}}</code><div :class="['portrait','face-'+r.avatar]"></div><span>{{r.name}}<small>{{r.wins}} {{t('thắng','wins')}} · {{r.losses}} {{t('thua','losses')}}</small></span><b>{{r.elo}} ELO</b></div></template>
  <template v-else>
   <div v-for="r in rows" class="list-row"><code>#{{r.rank}}</code><span>{{r.opponents.join(' · ')}}<small>{{maps[r.map]}} · {{new Date(r.endedAt*1000).toLocaleDateString(g.settings.lang==='vi'?'vi-VN':'en-US')}}</small></span><small>{{r.hits}}/{{r.attempts}} {{t('trúng','hits')}}</small><b>+{{r.xp}} XP<small v-if="r.ranked">{{r.eloDelta>0?'+':''}}{{r.eloDelta}} ELO</small></b></div>
   <div class="choices mt-4" v-if="rows.length===50||page>1"><button :disabled="page===1" @click="page--;load()">{{t('Trước','Previous')}}</button><button :disabled="rows.length<50" @click="page++;load()">{{t('Sau','Next')}}</button></div>
  </template>
 </template>
 <template v-if="g.panel==='help'"><div class="guide" v-for="([heading,body],i) in guides"><h3>0{{i+1}} &nbsp; {{heading}}</h3><p>{{body}}</p></div><button class="cta" @click="close">{{t('Đã rõ','Understood')}}</button></template>
 </div>
</section>
</div>
</template>
