/* Support row in the floating contact menu (added 2026-12-26): one extra row after WhatsApp, links to the support page */
(function(){try{var p=document.getElementById('lau-p');if(!p||p.querySelector('a.lr.sp'))return;var w=p.querySelector('a.lr.wa');if(!w||!w.parentNode)return;var ja=/^ja/i.test(document.documentElement.lang||'')||/^\/cleaning\/ja\//.test(location.pathname);var a=document.createElement('a');a.className='lr sp';a.href='/hooks/support.php';var t=ja?'サポートに連絡':'Contact support',s=ja?'スタッフ対応時間内はお電話も可能です。時間外はメッセージをお送りください。':'Call during staffed hours, or send us a message.';a.innerHTML='<span class="lic"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 13v-1a8 8 0 0116 0v1"/><rect x="3" y="13" width="4" height="6" rx="1.5"/><rect x="17" y="13" width="4" height="6" rx="1.5"/><path d="M19 19a3 3 0 01-3 3h-3"/></svg></span><div><b></b><span></span></div><svg class="ar" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>';a.querySelector('b').textContent=t;a.querySelector('div span').textContent=s;w.parentNode.insertBefore(a,w.nextSibling)}catch(e){}})();
(function(){var h=document.querySelector('header.top');if(!h)return;var mq=window.matchMedia('(max-width:960px)');
[].forEach.call(h.querySelectorAll('.mt'),function(a){a.addEventListener('click',function(e){if(!mq.matches)return;var m=a.parentNode;if(!m.classList.contains('open')){e.preventDefault();[].forEach.call(h.querySelectorAll('.mi.open'),function(x){x.classList.remove('open')});m.classList.add('open');a.setAttribute('aria-expanded','true')}})});
document.addEventListener('keydown',function(e){if(e.key==='Escape'){h.classList.add('nohover');var f=document.activeElement;if(f&&h.contains(f))f.blur();setTimeout(function(){h.classList.remove('nohover')},400)}});
h.addEventListener('mouseleave',function(){h.classList.remove('nohover')});
})();
(function(){var l=document.getElementById('lau');if(!l)return;var b=l.querySelector('.lau-b');l.classList.add('js');
function set(o){l.classList.toggle('open',o);b.setAttribute('aria-expanded',o?'true':'false');if(!o&&l.contains(document.activeElement))document.activeElement.blur()}
b.addEventListener('click',function(e){e.stopPropagation();set(!l.classList.contains('open'))});
document.addEventListener('click',function(e){if(l.classList.contains('open')&&!l.contains(e.target))set(false)});
document.addEventListener('keydown',function(e){if(e.key==='Escape'&&l.classList.contains('open')){set(false);b.focus()}});
})();

/* AI chat assistant: loads only when /cleaning/assets/chat-live.txt exists (created after the API key is installed and tested) */
(function(){if(window.__ecChatL)return;window.__ecChatL=1;fetch('/cleaning/assets/chat-live.txt',{method:'HEAD',cache:'no-cache'}).then(function(r){if(!r.ok)return;var s=document.createElement('script');s.src='/cleaning/assets/ec-chat.js?v=1219';s.defer=true;document.body.appendChild(s)}).catch(function(){})})();
