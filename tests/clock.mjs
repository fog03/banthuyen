// Real wall-clock integration check. Run only against an empty disposable server.
import assert from 'node:assert/strict'
import {setTimeout as wait} from 'node:timers/promises'
import {randomUUID} from 'node:crypto'
const url = process.env.NAVAL_URL || 'http://127.0.0.1:8090'
async function send(path, client, body) {
  const r = await fetch(url+'/api/'+path,{method:body?'POST':'GET',body:JSON.stringify(body),
    headers:{'Content-Type':'application/json',Accept:'application/json',Authorization:'Bearer '+(client?.token||'')}})
  const data = await r.json()
  assert.equal(r.status,200,JSON.stringify(data.error ?? data.message))
  return data.room ?? data
}
const [a,b] = await Promise.all([send('guest',null,{}),send('guest',null,{})])
const options = {capacity:2,mode:'standard',ranked:true}
const [one,two] = await Promise.all([send('quick',a,options),send('quick',b,options)])
assert.equal(one.code,two.code)
const path = 'rooms/'+one.code
const act=(client,type,fields={})=>send(path+'/actions',client,{type,nonce:randomUUID(),...fields})
const fleet=[0,20,40,60,80].map(cell=>({cell,vertical:false}))
for (const player of [a,b]) await act(player,'ready',{fleet})
const state=await act(one.host===a.user.id?a:b,'start')
const offline=state.current===a.user.id?a:b
const remaining=offline===a?b:a
const hit=await act(offline,'fire',{turn:state.turn,target:remaining.user.id,cell:0})
assert.equal(hit.followUp,true)
assert.equal(hit.current,offline.user.id)
const disconnected=await act(offline,'disconnect')
const lostAt=disconnected.players.find(p=>p.id===offline.user.id).disconnectedAt
console.log('Quick match',one.code,'started. Checking 30s skip and 60s forfeit.')
for(let n=1;n<=12;n++){
  await wait(5000)
  if(n<12) await act(remaining,'ping')
  if(n===7) {
    const s=await send(path,remaining)
    assert.equal(s.turn,3)
    assert.equal(s.followUp,false)
    assert.equal(s.current,remaining.user.id)
    assert.equal(s.log[1].type,'timeout')
    assert.equal(s.log[1].at,hit.deadline)
  }
}
await wait(1000)
const result=await send(path,remaining)
assert.equal(result.phase,'FINISHED')
assert.equal(result.endedAt,lostAt+60)
assert.equal(result.players.find(p=>p.rank===1).id,remaining.user.id)
assert.equal(result.log.at(-1).type,'disconnect')
const [r1,r2]=await Promise.all([send(path+'/rematch',a,{}),send(path+'/rematch',b,{})])
assert.equal(r1.code,r2.code)
assert.notEqual(r1.code,one.code)
assert.equal(r1.private,true)
for(const client of [a,b])await send('rooms/'+r1.code+'/actions',client,{type:'leave',nonce:randomUUID()})
console.log('OK: 30s turn, 60s disconnect forfeit, same rematch for both players.')
