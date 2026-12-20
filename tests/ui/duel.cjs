const {start,shot,launch}=require('./preview.cjs')
const assert=require('node:assert/strict')
;(async()=>{
 const b=await launch()
 let p,q
 try{
 [p,q]=await Promise.all([start(b,1366,768),start(b,1180,820)])
 await shot(p,'main-final')
 await p.locator('.profile').click()
 await p.locator('.panel input').fill('Hải Đăng')
 await p.locator('.panel .portraits button').nth(0).click()
 await p.locator('.panel .cta').click()
 await p.locator('.profile').getByText('Hải Đăng').waitFor()
 await q.locator('.lang').click()
 await q.getByText('Commanders & Fleet').click()
 await shot(q,'commanders')
 await q.locator('.panel-top button').click()
 for(const pg of [p,q]){
 await pg.locator('.play').click()
 await pg.locator('.panel .cta').click()
 await pg.waitForSelector('.lobby')
 }
 await p.locator('.seat').nth(1).waitFor()
 assert.equal(await p.locator('.invite code').innerText(),await q.locator('.invite code').innerText())
 for (const pg of [p,q]){
 await pg.locator('.deploy .cta').first().click()
 await pg.waitForSelector('.ready')
 await pg.locator('.ready').click()
 }
 await p.locator('.start').click()
 await q.waitForSelector('.battle')
 await p.waitForSelector('.battle')
 const [shooter,defender]=await p.locator('.ticker.mine').count()?[p,q]:[q,p]
 // Use only the defender's own visible board to choose two known hits and a miss.
 const own=defender.locator('.zone').first()
 const cells=await own.locator('.chart-cell').evaluateAll(nodes=>nodes.map(n=>({
   i:n.dataset.cell,ship:/, (tàu|ship)$/.test(n.getAttribute('aria-label'))
 })))
 assert.equal(cells.filter(c=>c.ship).length,17)
 const fire=async cell=>{
   await shooter.locator('.zone').nth(1).locator('[data-cell="'+cell.i+'"]').click()
   await shooter.locator('.fire').click()
 }
 for(const cell of cells.filter(c=>c.ship).slice(0,2)){
   await fire(cell)
   await own.locator('.strike[data-cell="'+cell.i+'"]').waitFor()
   await shooter.locator('.ticker.mine .your-turn').filter({hasText:/Trúng! Bắn tiếp|Hit! Fire again/}).waitFor()
   await shooter.locator('.fire:disabled').waitFor()
   assert.equal(await defender.locator('.ticker.mine').count(),0)
 }
 await shot(shooter,'hit-follow-up')
 await shooter.reload()
 await shooter.locator('.ticker.mine .your-turn').filter({hasText:/Trúng! Bắn tiếp|Hit! Fire again/}).waitFor()
 await fire(cells.find(c=>!c.ship))
 await defender.locator('.ticker.mine').waitFor()
 await shooter.locator('.ticker:not(.mine)').waitFor()
 await shot(p,'duel')
 await shot(q,'duelEnglish')
 await q.locator('.retreat').click();await q.locator('.danger').click()
 await p.waitForSelector('.results')
 await p.locator('.results .secondary').click()
 await p.waitForSelector('.home')
 await p.locator('.profile').click()
 await shot(p,'profile')
 console.log('OK 1v1 public matchmaking, account, localization, receipts')
 }catch(e){
 for(const pg of [p,q])if(pg)console.log((await pg.locator('body').innerText()).slice(0,500))
 throw e
 }finally{await b.close()}
})().catch(e=>{console.error(e);process.exitCode=1})
