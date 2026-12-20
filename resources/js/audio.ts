export interface Settings {
  lang:'vi'|'en', animation:boolean, graphics:boolean, shake:boolean,
  music:number, ambience:number, effects:number, mute:boolean
}

// Everything is synthesized locally; sound events are consumers of server state.
class AudioManager {
  ctx?:AudioContext
  music?:GainNode
  sea?:GainNode
  fx?:GainNode
  map=0
  step=0
  unlock(s:Settings) {
    if(this.ctx){if(this.ctx.state==='suspended') void this.ctx.resume();return}
    if(!window.AudioContext)return
    const c=this.ctx=new AudioContext()
    const out=()=>{const g=c.createGain();g.connect(c.destination);return g}
    this.music=out();this.sea=out();this.fx=out();this.update(s)
    setInterval(()=>{
      if(c.state!=='running'||document.hidden)return
      if(this.step%2===0)this.noise(4.5,[520,850,1200,290,420][this.map],.32,this.sea!,1.7)
      const root=[73.42,82.41,55,61.74,65.41][this.map]
      const sequence=[1,2,3,2,1.5,2,2.378,1.78]
      if(this.step%4===0)this.tone(root,6,.085,'triangle',this.music!,0,.8)
      this.tone(root*sequence[this.step++%8]*2,2.6,.035,'sine',this.music!,0,.28)
    },1350)
  }
  update(s:Settings){
    if(!this.ctx)return
    for(const [bus,vol] of [[this.music,s.music],[this.fx,s.effects],[this.sea,s.ambience]] as const)
      bus!.gain.setTargetAtTime(s.mute?0:vol/100,this.ctx.currentTime,.04)
  }
  tone(hz:number,duration:number,v:number,kind:OscillatorType='sine',bus=this.fx!,delay=0,rise=.012,end=hz){
    if(!this.ctx)return
    const c=this.ctx,t=c.currentTime+delay,o=c.createOscillator(),g=c.createGain()
    o.type=kind;o.frequency.value=hz;o.frequency.exponentialRampToValueAtTime(end,t+duration)
    g.gain.setValueAtTime(0,t);g.gain.linearRampToValueAtTime(v,t+rise)
    g.gain.exponentialRampToValueAtTime(.0001,t+duration)
    o.connect(g).connect(bus);o.start(t);o.stop(t+duration)
  }
  noise(duration:number,cut:number,v:number,bus=this.fx!,rise=.01){
    if(!this.ctx)return
    const c=this.ctx,t=c.currentTime,o=c.createBufferSource(),g=c.createGain(),f=c.createBiquadFilter()
    o.buffer=c.createBuffer(1,Math.floor(duration*c.sampleRate),c.sampleRate)
    const data=o.buffer.getChannelData(0)
    for(let i=0;i<data.length;i++)data[i]=Math.random()*2-1
    f.type='lowpass';f.frequency.value=cut
    g.gain.setValueAtTime(0,t);g.gain.linearRampToValueAtTime(v,t+rise);g.gain.exponentialRampToValueAtTime(.0001,t+duration)
    o.connect(f).connect(g).connect(bus);o.start()
  }
  play=(cue:string)=>{
    switch(cue){
      case 'victory': case 'defeat':
        (cue==='victory'?[220,277,330,440,554]:[330,277,220,165,110]).forEach((n,i)=>this.tone(n,1.8,.24,'triangle',this.fx,i*.18));break
      case 'turn': this.tone(490,.42,.11);this.tone(700,.8,.12,'sine',this.fx,.12);break
      case 'fire': this.noise(.65,1800,.7);this.tone(240,.65,.43,'triangle',this.fx,0,.01,37);break
      case 'hit': this.noise(1.35,920,1);this.tone(90,1.3,.5,'sine',this.fx,0,.01,25);break
      case 'miss':this.noise(.9,3800,.48,this.fx,.16);break
      case 'scan': this.tone(1032,1.5,.13);break
      case 'horn':this.tone(104,2,.16,'sawtooth',this.fx,0,.27);this.tone(156,2,.1,'triangle',this.fx,0,.28);break
      case 'warning':this.tone(880,.35,.12);break
      default:this.tone(640,.09,.075,'sine',this.fx,0,.003,280)
    }
  }
}
export const audio=new AudioManager()
