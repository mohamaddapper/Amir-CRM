(function(){
  const fa='۰۱۲۳۴۵۶۷۸۹';
  function digits(s){return s.replace(/[0-9]/g,c=>fa[c]);}
  function g2j(gy,gm,gd){var gdm=[0,31,59,90,120,151,181,212,243,273,304,334],jy=gy<=1600?0:979;gy-=gy<=1600?621:1600;var gy2=gm>2?gy+1:gy;var days=365*gy+Math.floor((gy2+3)/4)-Math.floor((gy2+99)/100)+Math.floor((gy2+399)/400)-80+gd+gdm[gm-1];jy+=33*Math.floor(days/12053);days%=12053;jy+=4*Math.floor(days/1461);days%=1461;if(days>365){jy+=Math.floor((days-1)/365);days=(days-1)%365;}var jm=days<186?1+Math.floor(days/31):7+Math.floor((days-186)/30);var jd=1+(days<186?days%31:(days-186)%30);return [jy,jm,jd];}
  function transform(s){return s.replace(/\b(20\d{2})-(\d{2})-(\d{2})\b/g,function(_,y,m,d){var j=g2j(+y,+m,+d);return digits(j[0]+'/'+String(j[1]).padStart(2,'0')+'/'+String(j[2]).padStart(2,'0'));}).replace(/\d+/g,digits);}
  function walk(n){if(n.nodeType===3){n.nodeValue=transform(n.nodeValue);return;} if(n.nodeType!==1||['SCRIPT','STYLE','INPUT','TEXTAREA'].includes(n.tagName))return; for(const c of n.childNodes)walk(c);}
  document.addEventListener('DOMContentLoaded',()=>walk(document.body));
})();
  document.documentElement.style.fontFamily='Vazirmatn,Tahoma,Arial,sans-serif';
  document.addEventListener('DOMContentLoaded',function(){document.querySelectorAll('body,body *').forEach(function(el){el.style.fontFamily='Vazirmatn,Tahoma,Arial,sans-serif';});});
