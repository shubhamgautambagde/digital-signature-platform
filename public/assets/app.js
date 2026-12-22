// Signature capture: draw / type (script-style) / upload. Canvas exports JPEG on white.
(function(){
  var form=document.getElementById('sign-form'); if(!form) return;
  var mode='draw';
  document.querySelectorAll('[data-sig-tab]').forEach(function(b){b.addEventListener('click',function(){
    mode=b.getAttribute('data-sig-tab');
    document.querySelectorAll('[data-sig-panel]').forEach(function(p){p.hidden=p.getAttribute('data-sig-panel')!==mode;});
    if(mode==='type') renderTyped();
  });});
  function white(c){var x=c.getContext('2d');x.fillStyle='#fff';x.fillRect(0,0,c.width,c.height);return x;}
  var canvas=document.getElementById('sig-canvas'),ctx=white(canvas),drawing=false,dirty=false;
  ctx.lineWidth=2.5;ctx.lineCap='round';ctx.strokeStyle='#111';
  function pos(ev){var r=canvas.getBoundingClientRect();var t=ev.touches?ev.touches[0]:ev;
    return {x:(t.clientX-r.left)*canvas.width/r.width,y:(t.clientY-r.top)*canvas.height/r.height};}
  function start(ev){drawing=true;dirty=true;var p=pos(ev);ctx.beginPath();ctx.moveTo(p.x,p.y);ev.preventDefault();}
  function move(ev){if(!drawing)return;var p=pos(ev);ctx.lineTo(p.x,p.y);ctx.stroke();ev.preventDefault();}
  function end(){drawing=false;}
  canvas.addEventListener('mousedown',start);canvas.addEventListener('mousemove',move);
  window.addEventListener('mouseup',end);
  canvas.addEventListener('touchstart',start,{passive:false});canvas.addEventListener('touchmove',move,{passive:false});
  canvas.addEventListener('touchend',end);
  var clear=document.getElementById('sig-clear');
  if(clear)clear.addEventListener('click',function(){white(canvas);dirty=false;});
  var typeCanvas=document.getElementById('sig-type-canvas');
  function renderTyped(){var x=white(typeCanvas);var name=(document.getElementById('typed_name').value||'').trim();
    x.fillStyle='#111';x.font='italic 64px "Segoe Script","Brush Script MT",cursive';x.textBaseline='middle';
    x.fillText(name||'Type your name above',30,typeCanvas.height/2);}
  var typed=document.getElementById('typed_name');
  if(typed)typed.addEventListener('input',function(){if(mode==='type')renderTyped();});
  form.addEventListener('submit',function(){
    var out=document.getElementById('signature_data');
    if(mode==='draw'&&dirty)out.value=canvas.toDataURL('image/jpeg',0.92);
    else if(mode==='type'){renderTyped();out.value=typeCanvas.toDataURL('image/jpeg',0.92);}
    else out.value=''; // upload mode: file input carries it
  });
})();
