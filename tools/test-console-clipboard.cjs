const assert=require('node:assert/strict'),src=require('fs').readFileSync('console/view.js','utf8');
const type=new Function(src.slice(src.indexOf('const keyPairs'),src.indexOf('const paste ='))+';return typeGuestCredential')();
const all=Array.from({length:95},(_,i)=>String.fromCharCode(32+i)).join('');
let shifted=false;const keys=[];type({sendKey(k,c,d){if(c==='ShiftLeft'){shifted=d;return}assert.ok(c);keys.push(c+'-'+shifted)},focus(){}},all);
assert.equal(new Set(keys).size,96);assert.equal(keys.at(-1),'Enter-false');assert(!shifted);console.log('95 ASCII OK');
const elements = new Map();
const document = {querySelector(id) {
    if (!elements.has(id)) elements.set(id, {
        value:'', focus(){}, select(){}, showModal(){this.open=true}, close(){this.open=false;this.onclose()}
    });
    return elements.get(id);
}};
const code=src.slice(src.indexOf('const keyPairs'),src.indexOf('history.replaceState'));
const connect=new Function('document','powerResult','confirm',code+';return connectClipboard')(document,{},()=>false);
const events=[];
connect({focus(){},addEventListener(){},sendKey(k,c){events.push(c)}});
const paste=document.querySelector('#paste-text'), field=document.querySelector('#clipboard-input'), submit=document.querySelector('#clipboard-send');
async function insert(value){paste.onclick();field.value=value;await submit.onclick()}
(async()=>{
    await insert('aB!\r\n');
    assert.deepEqual(events,['KeyA','ShiftLeft','KeyB','ShiftLeft','ShiftLeft','Digit1','ShiftLeft']);
    assert.equal(field.value,'');
    events.length=0;
    for(const bad of ['a\nb','x\t','\u042f','x'.repeat(4097)])await insert(bad);
    assert.equal(events.length,0);
    const pending=insert('abcdefgh');
    document.querySelector('#clipboard-close').onclick();
    await pending;
    assert.equal(events.length,4);
    connect({getSelection(){return 'test'},onSelectionChange(){},focus(){},paste(t){events.push(t)}});
    await insert('\u042f\n');
    assert.equal(events.at(-1),'\u042f');
    console.log('PASS paste, validation, multiline cancellation, interruption and LXC Unicode');
})().catch(e=>{console.error(e);process.exitCode=1});
