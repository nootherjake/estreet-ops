const assert=require('assert/strict'),fs=require('fs'),vm=require('vm');
const source=fs.readFileSync(process.argv[2],'utf8');
const start=source.indexOf('  function updateHumanState()'),end=source.indexOf("  $('#ecc-f').onsubmit",start);
assert(start!==-1&&end>start);
const code=source.slice(start,end);
const msgs=[],polls=[],events=[],xhr=[];
let apiResponses=[], keyCount=0;
const elem={style:{},children:[],classList:{contains:()=>true},appendChild(){},focus(){},disabled:false,value:''};
const ctx={T:{sub:'Help',done:'Done',err:'Error',rate:'Rate',quoteUrl:'/quote',quote:'Quote'},ja:false,
 sid:'f'.repeat(24),handoff:null,hist:[],pendingHuman:null,busy:false,ta:{...elem},sendBtn:{...elem},chips:{...elem},p:{...elem},msgsEl:{...elem},
 document:{hidden:false,addEventListener(){},createElement(){return {...elem}}},
 window:{esFunnelEvent(...x){events.push(x)}},$:()=>({...elem}),add(...a){msgs.push(a);return {innerHTML:'',textContent:''}},
 note(t){msgs.push(t)},save(){},saveHandoff(){},secureId:()=> (++keyCount).toString(16).padStart(32,'0'),setInterval(fn){polls.push(fn)},render(){},fmt:x=>x,esc:x=>x,API:'/AI',
 hbReq(act,extra){calls.push({act,extra});return Promise.resolve(apiResponses.shift()||{ok:true,state:'human',messages:[],cursor:2})},
 XMLHttpRequest:class{constructor(){xhr.push(this)}open(method,url){this.url=url}setRequestHeader(){}send(json){this.sent=JSON.parse(json)}},
 };
const calls=[];vm.createContext(ctx);vm.runInContext(code,ctx);
const flush=()=>new Promise(r=>setImmediate(r));
(async()=>{
 ctx.send('Please connect me');
 assert.equal(xhr.length,1);assert.equal(xhr[0].url,'/AI');assert.equal(xhr[0].sent.supports_handoff,true,'feature-capable client explicitly opts into handover');
 xhr[0].status=200;xhr[0].responseText=JSON.stringify({ok:true,reply:'Team will help here',submitted:true,handoff:{id:'b'.repeat(32),token:'c'.repeat(64),cursor:1}});xhr[0].onload();
 assert.equal(ctx.handoff.state,'waiting');assert.equal(events.length,2);
 apiResponses.push({ok:true,seq:2},{ok:true,state:'human',messages:[{seq:3,text:'Hello from the coordinator'}],cursor:3});
 ctx.send('Thanks, what time?');await flush();await flush();
 assert.equal(xhr.length,1,'no AI request after handover');
 assert.equal(calls[0].act,'message');assert.equal(calls[0].extra.text,'Thanks, what time?');
 assert(ctx.hist.some(m=>m.content==='Hello from the coordinator'&&m.role==='human'),'human reply appears');
 assert.equal(ctx.handoff.cursor,3);
 apiResponses.push({ok:true,state:'human',messages:[{seq:3,text:'Hello from the coordinator'}],cursor:3});
 ctx.pollHuman();await flush();await flush();
 assert.equal(ctx.hist.filter(m=>m.hseq===3).length,1,'poll dedupe');
 apiResponses.push({ok:false},{ok:true,state:'human',messages:[],cursor:3});
 ctx.send('Retry me');await flush();await flush();
 assert.equal(ctx.ta.value,'Retry me','failed text restored');
 assert(ctx.pendingHuman,'retry key kept');
 const key=ctx.pendingHuman.key;
 apiResponses.push({ok:true,seq:4},{ok:true,state:'human',messages:[],cursor:4});
 ctx.send('Retry me');await flush();await flush();
 assert(calls.filter(c=>c.act==='message'&&c.extra.key===key).length>=2,'same retry key');
 assert.equal(ctx.hist.filter(m=>m.content==='Retry me').length,1);
 assert.equal(xhr.length,1);
 console.log('AI handover, analytics preserved, human routing, transcript polling and retry tests passed');
})().catch(e=>{console.error(e);process.exit(1)});
