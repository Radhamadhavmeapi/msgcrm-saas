/* MsgCRM WhatsApp chat widget */
(function () {
  if (window.__msgcrmWidget) return; window.__msgcrmWidget = true;
  var c = {!! $cfg !!};
  if (!c.mobile && window.matchMedia('(max-width: 640px)').matches) return;
  var side = c.position === 'left' ? 'left' : 'right';
  var root = document.createElement('div');
  root.setAttribute('style', 'position:fixed;bottom:20px;' + side + ':20px;z-index:2147483000;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;');
  var bubble = document.createElement('div');
  bubble.setAttribute('role', 'dialog');
  bubble.setAttribute('style', 'display:none;max-width:260px;margin-bottom:12px;background:#fff;color:#111b21;border-radius:14px;padding:12px 14px;box-shadow:0 10px 30px rgba(0,0,0,.18);font-size:14px;line-height:1.4;');
  var who = document.createElement('div'); who.textContent = c.agent || ''; who.setAttribute('style', 'font-weight:600;font-size:12px;margin-bottom:4px;color:#555;' + (c.agent ? '' : 'display:none;'));
  var msg = document.createElement('div'); msg.textContent = c.greeting || '';
  var close = document.createElement('button'); close.type = 'button'; close.setAttribute('aria-label', 'Close'); close.textContent = '×';
  close.setAttribute('style', 'position:absolute;margin-top:-10px;' + side + ':' + '-4px;border:0;background:transparent;font-size:16px;cursor:pointer;color:#888;');
  bubble.appendChild(close); bubble.appendChild(who); bubble.appendChild(msg);
  var btn = document.createElement('a');
  btn.href = c.url; btn.target = '_blank'; btn.rel = 'noopener';
  btn.setAttribute('aria-label', c.button || 'Chat on WhatsApp');
  btn.setAttribute('style', 'display:inline-flex;align-items:center;gap:8px;background:' + c.color + ';color:#fff;text-decoration:none;border-radius:999px;padding:12px 18px;box-shadow:0 8px 24px rgba(0,0,0,.2);font-weight:600;font-size:15px;float:' + side + ';');
  btn.innerHTML = '<svg width="22" height="22" viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm5.3 14.1c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.3-.7-2.8-1.1-4.6-3.9-4.7-4.1-.1-.2-1.1-1.5-1.1-2.9s.7-2 1-2.3c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .5l-.3.5-.4.4c-.1.1-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.1 1.3 2.4 1.5.3.1.5.1.6-.1l.9-1.1c.2-.3.4-.2.6-.1l1.9.9c.3.1.5.2.5.3.1.2.1.7-.1 1.3Z"/></svg>';
  var label = document.createElement('span'); label.textContent = c.button || ''; btn.appendChild(label);
  root.appendChild(bubble); root.appendChild(btn);
  close.onclick = function () { bubble.style.display = 'none'; try { sessionStorage.setItem('msgcrm-closed', '1'); } catch (e) {} };
  function mount() { document.body.appendChild(root); var closed = false; try { closed = sessionStorage.getItem('msgcrm-closed') === '1'; } catch (e) {} if (c.greeting && !closed) setTimeout(function () { bubble.style.display = 'block'; }, (c.delay || 0) * 1000); }
  if (document.body) mount(); else document.addEventListener('DOMContentLoaded', mount);
})();
