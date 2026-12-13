// Animacja tła hero (wariant B): spirograf rysowany na żywo w <svg id="spg">. Do podpięcia w front-page.php.
{
const svg=document.getElementById('spg');
if(svg){
const NS='http://www.w3.org/2000/svg',C=200,R=188;
const mk=(t,a)=>{const e=document.createElementNS(NS,t);for(const k in a)e.setAttribute(k,a[k]);svg.appendChild(e);return e};
// losowe, niewspółmierne proporcje: każda wizyta daje inny wzór, który się nie zamyka
const rnd=(a,b)=>a+Math.random()*(b-a);
const a=R*rnd(.48,.64), b=a*rnd(.34,.52), d=b*rnd(.55,.95);
const w2=rnd(1.3,2.1)*(Math.random()<.5?-1:1); // druga przekładnia, niezależna prędkość
const old=mk('path',{opacity:.16,'stroke-width':.7}), fresh=mk('path',{opacity:.5,'stroke-width':.9});
mk('circle',{cx:C,cy:C,r:R,opacity:.35});
const A=mk('circle',{r:a,opacity:.45}), B=mk('circle',{r:b,opacity:.7});
const armA=mk('line',{opacity:.25}), pen=mk('circle',{r:5,fill:'#538ea6',stroke:'none'});
let t=0;const pts=[],MAX=9000,REC=700;
function step(dt){
  t+=dt;
  // koło A toczy się wewnątrz pierścienia
  const th=t, ax=C+(R-a)*Math.cos(th), ay=C+(R-a)*Math.sin(th), rotA=-(R-a)/a*th;
  // koło B toczy się wewnątrz koła A, z własną prędkością
  const ph=rotA+w2*t, bx=ax+(a-b)*Math.cos(ph), by=ay+(a-b)*Math.sin(ph), rotB=rotA-(a-b)/b*(w2*t);
  const px=bx+d*Math.cos(rotB), py=by+d*Math.sin(rotB);
  return [ax,ay,bx,by,px,py];
}
function draw(s){
  A.setAttribute('cx',s[0]);A.setAttribute('cy',s[1]);B.setAttribute('cx',s[2]);B.setAttribute('cy',s[3]);
  armA.setAttribute('x1',s[2]);armA.setAttribute('y1',s[3]);armA.setAttribute('x2',s[4]);armA.setAttribute('y2',s[5]);
  pen.setAttribute('cx',s[4]);pen.setAttribute('cy',s[5]);
  const p=pts.map((q,i)=>(i?'L':'M')+q[0].toFixed(1)+' '+q[1].toFixed(1));
  old.setAttribute('d',p.join(''));fresh.setAttribute('d',p.slice(-REC).map((x,i)=>i?x:'M'+x.slice(1)).join(''));
}
const still=matchMedia('(prefers-reduced-motion: reduce)').matches;
if(still){let s;for(let i=0;i<5000;i++){s=step(.012);pts.push([s[4],s[5]])}draw(s)}
else{
  // start z krótkim śladem, potem powolny ruch
  for(let i=0;i<3000;i++){const s=step(.012);pts.push([s[4],s[5]])}
  let last=performance.now(),acc=0;
  const loop=now=>{const dt=Math.min(now-last,100)/1000;last=now;acc+=dt;
    if(acc>=1/30){const n=Math.round(acc*30);let s;for(let i=0;i<n;i++){s=step(.0045);pts.push([s[4],s[5]])}
      if(pts.length>MAX)pts.splice(0,pts.length-MAX);draw(s);acc=0}
    requestAnimationFrame(loop)};
  requestAnimationFrame(loop);
}
}
}
