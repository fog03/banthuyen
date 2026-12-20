const {chromium}=require('playwright-core')
const path=require('node:path')
const assert=require('node:assert/strict')
const host=process.env.NAVAL_URL||'http://127.0.0.1:8090'
const exceptions=[]
async function launch(){
  return chromium.launch({executablePath:process.env.CHROME_PATH||(process.platform==='win32'?'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe':'/usr/bin/google-chrome'),headless:true,args:['--enable-unsafe-swiftshader']})
}
async function shot(p,name){
  await p.waitForTimeout(450)
  const width=await p.evaluate(()=>document.documentElement.scrollWidth)
  assert.ok(width<=p.viewportSize().width,name+': horizontal overflow')
  assert.deepEqual(exceptions,[])
  console.log(name,width)
  if(process.env.NAVAL_SCREENSHOTS)await p.screenshot({path:path.join(process.env.NAVAL_SCREENSHOTS,name+'.png'),fullPage:true})
}
async function start(b,width=1440,height=900){
  const p=await b.newPage({viewport:{width,height}})
  p.on('pageerror',e=>exceptions.push(e.message))
  p.on('response',r=>{if(r.status()>=400)exceptions.push(r.status()+' '+r.url())})
  p.setDefaultTimeout(8500)
  await p.goto(host)
  await p.waitForSelector('.profile')
  await p.waitForSelector('.mast-status:not(.lost)')
  await p.waitForTimeout(550)
  return p
}
module.exports={launch,start,shot,host}
