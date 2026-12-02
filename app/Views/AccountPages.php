<?php

/**
 * Open Geode Index
 * Module: Views/AccountPages
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function render_messages() {
    $user = current_user();
    if (!$user) { header('Location: /login'); exit; }
    $target = isset($_GET['to']) && is_scalar($_GET['to']) && preg_match('/^[A-Za-z0-9-]{1,39}$/', (string)$_GET['to']) ? (string)$_GET['to'] : '';
    ui_header('Messages - Open Geode Index', 'Private messages between Open Geode Index users.');
    ?>
    <style>
      body:has(.messages-shell){overflow:hidden;}
      body:has(.messages-shell) main.site-container{width:100%!important;max-width:none!important;height:calc(100vh - var(--ogi-nav-height,62px));height:calc(100dvh - var(--ogi-nav-height,62px));min-height:0!important;margin:0!important;padding:18px clamp(16px,2.4vw,36px) 20px!important;display:flex;flex-direction:column;overflow:hidden;}
      body:has(.messages-shell) main.site-container>div:first-child{flex:0 0 auto;margin-bottom:14px!important;}
      .messages-shell{display:grid;grid-template-columns:minmax(280px,360px) minmax(0,1fr);flex:1;min-height:0;height:auto;border:1px solid var(--bs-border-color);border-radius:8px;overflow:hidden;background:var(--bs-body-bg);}
      .messages-sidebar{display:flex;flex-direction:column;min-width:0;min-height:0;border-right:1px solid var(--bs-border-color);background:#0d1117;}
      .messages-thread-list{flex:1;min-height:0;max-height:none;overflow-y:auto;overscroll-behavior-y:contain;}
      .message-thread{width:100%;display:flex;align-items:center;gap:12px;text-align:left;padding:14px 14px;border:0;border-bottom:1px solid var(--bs-border-color);background:transparent;color:inherit;}
      .message-thread:hover,.message-thread.active{background:rgba(255,255,255,.055);}
      .message-thread img,.message-partner-avatar{width:44px;height:44px;flex:0 0 44px;object-fit:cover;border-radius:5px;}
      .messages-panel{display:flex;min-width:0;min-height:0;flex-direction:column;}
      .messages-empty{display:flex;flex:1;min-height:380px;align-items:center;justify-content:center;text-align:center;color:var(--bs-secondary-color);padding:24px;}
      .messages-active{display:flex;flex:1;min-height:0;flex-direction:column;}
      .messages-conversation-head{padding:12px 16px;border-bottom:1px solid var(--bs-border-color);}
      .messages-feed{display:flex;flex:1;min-height:0;max-height:none;flex-direction:column;gap:14px;overflow-y:auto;padding:22px clamp(16px,2.2vw,30px);overscroll-behavior-y:contain;scroll-behavior:smooth;}
      .message-row{display:flex;width:100%;}
      .message-row.mine{justify-content:flex-end;}
      .message-bubble{max-width:min(82%,780px);padding:12px 15px;border:1px solid var(--bs-border-color);border-radius:7px;background:var(--bs-secondary-bg);white-space:normal;overflow-wrap:anywhere;line-height:1.55;font-size:15px;}
      .message-row.mine .message-bubble{background:rgba(13,110,253,.14);border-color:rgba(13,110,253,.35);}
      .message-meta{display:flex;align-items:center;gap:9px;font-size:.72rem;color:var(--bs-secondary-color);margin-top:5px;flex-wrap:wrap;}
      .message-read-status{color:var(--bs-info);white-space:nowrap;}
      .message-reply-button{border:0;background:none;padding:0;color:var(--bs-secondary-color);font-size:.72rem;text-decoration:none;}
      .message-reply-button:hover{color:var(--bs-link-color);text-decoration:underline;}
      .message-quoted{border-left:2px solid var(--bs-primary);background:rgba(127,127,127,.10);border-radius:3px;padding:6px 8px;margin-bottom:8px;font-size:.82rem;}
      .message-quoted-author{font-weight:600;color:var(--bs-secondary-color);margin-bottom:2px;}
      .message-replying{border:1px solid var(--bs-border-color);border-left:3px solid var(--bs-primary);border-radius:4px;padding:7px 10px;margin-bottom:9px;background:rgba(127,127,127,.07);}
      .message-replying-text{font-size:.82rem;color:var(--bs-secondary-color);overflow-wrap:anywhere;white-space:pre-wrap;}
      .message-compose{padding:16px clamp(16px,2.2vw,30px) 18px;border-top:1px solid var(--bs-border-color);background:#0d1117;}
      .message-compose textarea{resize:none;min-height:92px;max-height:220px;font-size:15px;line-height:1.55;}
      .markdown-preview{min-height:90px;max-height:280px;overflow-y:auto;padding:14px 16px;border:1px solid var(--bs-border-color);border-radius:6px;overflow-wrap:anywhere;}
      .markdown-preview>:last-child{margin-bottom:0;}
      .message-bubble p{margin:0 0 .4rem;}
      .message-bubble p:last-of-type{margin-bottom:0;}
      .message-bubble h1,.message-bubble h2,.message-bubble h3,.message-bubble h4,.message-bubble h5,.message-bubble h6{font-size:1rem;font-weight:700;margin:.35rem 0;}
      .message-bubble ul,.message-bubble ol{padding-left:1.25rem;margin:.3rem 0;}
      .message-bubble blockquote{margin:.4rem 0;padding-left:.7rem;border-left:2px solid var(--bs-border-color);color:var(--bs-secondary-color);}
      .message-bubble a{color:var(--bs-link-color);overflow-wrap:anywhere;}
      .message-bubble code{padding:.08rem .25rem;border-radius:3px;background:rgba(0,0,0,.22);}
      .message-bubble pre{max-width:100%;overflow:auto;padding:8px;background:rgba(0,0,0,.25);border-radius:4px;}
      .message-bubble pre code{padding:0;background:transparent;}
      @media(max-width:767.98px){body:has(.messages-shell) main.site-container{padding:10px 0 0!important;height:calc(100dvh - var(--ogi-nav-height,58px));}.messages-shell{display:block;flex:1;height:auto;min-height:0;max-height:none;border-left:0;border-right:0;border-radius:0;}.messages-sidebar{height:100%;display:flex;flex-direction:column;border:0;}.messages-thread-list{flex:1;min-height:0;max-height:none;overflow-y:auto;padding-bottom:env(safe-area-inset-bottom);}.messages-panel{height:100%;min-height:0;}.messages-empty{min-height:100%;}.messages-active{height:100%;min-height:0;}.messages-feed{flex:1;min-height:0;max-height:none;padding:14px 12px;}.messages-conversation-head,.message-compose{padding:12px 14px;}.message-compose{padding-bottom:max(12px,env(safe-area-inset-bottom));background:var(--bs-body-bg);}.message-compose textarea{min-height:76px;max-height:170px;}.message-bubble{max-width:90%;}.messages-shell.mobile-thread-open .messages-sidebar{display:none;}.messages-shell:not(.mobile-thread-open) .messages-panel{display:none;}.message-mobile-back{display:inline-flex!important;flex:0 0 auto;}.message-thread{padding:14px;}.message-thread img{width:44px;height:44px;flex-basis:44px;}}
      @media(max-width:380px){.message-compose .small{font-size:.78rem!important;}.message-compose .btn{white-space:nowrap;}}
    </style>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <div><h2 class="h3 mb-1">Messages</h2><div class="text-secondary small">Private conversations with other users.</div></div>
      <button class="btn btn-sm btn-outline-light" type="button" id="messages-refresh"><i class="bi bi-arrow-clockwise me-1"></i>Refresh</button>
    </div>
    <div class="messages-shell">
      <aside class="messages-sidebar">
        <div class="px-3 py-3 border-bottom"><div class="d-flex align-items-center justify-content-between mb-2"><span class="fw-semibold">Inbox</span><span class="small text-secondary" id="messages-thread-count"></span></div><input type="search" class="form-control form-control-sm" id="messages-search" placeholder="Search conversations…" autocomplete="off" aria-label="Search conversations"></div>
        <div class="messages-thread-list" id="messages-threads"><div class="p-3 text-secondary small">Loading conversations…</div></div>
      </aside>
      <section class="messages-panel">
        <div class="messages-empty" id="messages-empty"><div><i class="bi bi-chat-square-text fs-1 d-block mb-2"></i><div class="fw-semibold">Select a conversation</div><div class="small mt-1">Open a user profile to start a new one.</div></div></div>
        <div class="messages-active d-none" id="messages-active">
          <div class="messages-conversation-head d-flex align-items-center gap-2" id="messages-partner"></div>
          <div class="messages-feed" id="messages-feed"></div>
          <form class="message-compose" id="message-compose">
            <div id="message-replying" class="message-replying d-none"><div class="d-flex align-items-center justify-content-between gap-2 mb-1"><span class="small fw-semibold" id="message-replying-author">Replying</span><button type="button" class="btn-close" id="message-reply-cancel" aria-label="Cancel reply"></button></div><div class="message-replying-text" id="message-replying-text"></div></div>
            <div class="d-flex gap-2 mb-2"><button type="button" class="btn btn-sm btn-dark active" data-message-mode="write">Write</button><button type="button" class="btn btn-sm btn-dark" data-message-mode="preview">Preview</button><span class="small text-secondary ms-auto align-self-center">Markdown supported</span></div>
            <textarea class="form-control" id="message-body" maxlength="5000" placeholder="Write a message…" required aria-label="Message text"></textarea>
            <div id="message-preview" class="markdown-preview d-none"></div>
            <div class="d-flex align-items-center justify-content-between gap-2 mt-2"><span class="small text-secondary" id="message-status" role="status"></span><span class="small text-secondary ms-auto me-2" id="message-counter">0 / 5000</span><button type="submit" class="btn btn-primary btn-sm" id="message-send"><i class="bi bi-send me-1"></i>Send</button></div>
          </form>
        </div>
      </section>
    </div>
    <script>
    (() => {
      const csrf = <?=json_encode(CSRF_TOKEN)?>;
      const initialTarget = <?=json_encode($target)?>;
      const myUsername = <?=json_encode($user)?>;
      const threadsEl = document.getElementById('messages-threads');
      const emptyEl = document.getElementById('messages-empty');
      const activeEl = document.getElementById('messages-active');
      const partnerEl = document.getElementById('messages-partner');
      const feedEl = document.getElementById('messages-feed');
      const form = document.getElementById('message-compose');
      const bodyEl = document.getElementById('message-body');
      const statusEl = document.getElementById('message-status');
      let activeUser = '';
      let activeRequest = 0;
      let refreshInProgress = false;
      let lastMessagesSignature = '';
      let currentMessages = [];
      let replyTarget = null;
      const replyBox = document.getElementById('message-replying');
      const replyAuthorEl = document.getElementById('message-replying-author');
      const replyTextEl = document.getElementById('message-replying-text');
      const esc = value => { const node = document.createElement('div'); node.textContent = value == null ? '' : String(value); return node.innerHTML; };
      const stamp = value => { const date = value ? new Date(value) : null; return date && !isNaN(date) ? date.toLocaleString([], {dateStyle:'medium',timeStyle:'short'}) : ''; };
      async function api(url, options = {}) {
        const headers = Object.assign({'Accept':'application/json'}, options.headers || {});
        if (options.body && !headers['Content-Type']) headers['Content-Type'] = 'application/json';
        if (options.method && options.method !== 'GET') headers['X-CSRF-Token'] = csrf;
        const response = await fetch(url, Object.assign({}, options, {headers, cache:'no-store'}));
        const data = await window.ogiReadResponse(response);
        if (data.error) throw new Error(data.error);
        return data.payload || {};
      }
      let cachedThreads = [];
      function paintThreads() {
        const query = (document.getElementById('messages-search')?.value || '').trim().toLowerCase();
        const filtered = cachedThreads.filter(thread => [thread.username, thread.display_name, thread.last_message].some(value => String(value || '').toLowerCase().includes(query)));
        const countEl = document.getElementById('messages-thread-count');
        if (countEl) countEl.textContent = cachedThreads.length ? `${filtered.length}${query ? ' / ' + cachedThreads.length : ''}` : '';
        if (!cachedThreads.length) { threadsEl.innerHTML = '<div class="p-4 text-secondary small">No conversations yet. Open a user profile and choose Message to start one.</div>'; return; }
        if (!filtered.length) { threadsEl.innerHTML = '<div class="p-4 text-secondary small">No conversations match your search.</div>'; return; }
        threadsEl.innerHTML = filtered.map(thread => {
          const preview = (thread.last_message_by_me ? 'You: ' : '') + (thread.last_message || '');
          return `<button type="button" class="message-thread ${activeUser.toLowerCase() === String(thread.username).toLowerCase() ? 'active' : ''}" data-user="${esc(thread.username)}"><img src="${esc(thread.avatar_url || '')}" alt="" data-ogi-fallback><span class="min-w-0 flex-grow-1"><span class="d-flex align-items-center gap-2"><span class="fw-semibold text-truncate">${esc(thread.display_name || thread.username)}</span>${Number(thread.unread_count || 0) ? `<span class="badge text-bg-primary ms-auto">${Number(thread.unread_count)}</span>` : ''}</span><span class="d-block small text-secondary text-truncate">${esc(preview)}</span><span class="d-block small text-secondary">${esc(stamp(thread.last_message_at))}</span></span></button>`;
        }).join('');
      }
      function renderThreads(threads) { cachedThreads = Array.isArray(threads) ? threads : []; paintThreads(); }
      async function loadThreads() {
        const payload = await api('/v1/messages');
        renderThreads(payload.threads || []);
        const badge = document.getElementById('nav-message-count');
        if (badge) {
          const unread = Number(payload.unread_count || 0);
          badge.textContent = unread > 99 ? '99+' : String(unread);
          badge.classList.toggle('d-none', unread < 1);
        }
        return payload;
      }
      function renderMessages(messages, keepPosition = false) {
        const signature = JSON.stringify(messages.map(message => [message.id, message.body, message.created_at, message.read_at, message.reply_to]));
        if (signature === lastMessagesSignature) return false;
        const wasNearBottom = feedEl.scrollHeight - feedEl.scrollTop - feedEl.clientHeight < 100;
        const oldScrollTop = feedEl.scrollTop;
        currentMessages = messages;
        feedEl.innerHTML = messages.length ? messages.map(message => {
          const mine = String(message.sender).toLowerCase() === myUsername.toLowerCase();
          const readLabel = mine ? (message.read_at ? '<span class="message-read-status"><i class="bi bi-check2-all me-1"></i>Read</span>' : '<span><i class="bi bi-check2 me-1"></i>Sent</span>') : '';
          const quoted = message.reply_to ? `<div class="message-quoted"><div class="message-quoted-author">${esc(message.reply_to.sender)}</div><div>${esc(message.reply_to.body)}</div></div>` : '';
          return `<div class="message-row ${mine ? 'mine' : ''}"><div class="message-bubble">${quoted}${message.body_html || esc(message.body).replace(/\n/g,'<br>')}<div class="message-meta"><span>${esc(stamp(message.created_at))}</span>${readLabel}<button type="button" class="message-reply-button" data-reply-to="${Number(message.id)}"><i class="bi bi-reply me-1"></i>Reply</button></div></div></div>`;
        }).join('') : '<div class="text-secondary small text-center my-auto">No messages yet. Say hello.</div>';
        lastMessagesSignature = signature;
        if (!keepPosition || wasNearBottom) feedEl.scrollTop = feedEl.scrollHeight;
        else feedEl.scrollTop = oldScrollTop;
        return true;
      }
      function clearReplyTarget() {
        replyTarget = null;
        replyBox.classList.add('d-none');
        replyAuthorEl.textContent = 'Replying';
        replyTextEl.textContent = '';
      }
      function setReplyTarget(message) {
        if (!message) return;
        replyTarget = {id:Number(message.id), sender:String(message.sender || ''), body:String(message.body || '')};
        replyAuthorEl.textContent = 'Replying to ' + replyTarget.sender;
        replyTextEl.textContent = replyTarget.body.length > 240 ? replyTarget.body.slice(0,237) + '…' : replyTarget.body;
        replyBox.classList.remove('d-none');
        bodyEl.focus();
      }
      async function fetchActiveThread(username, requestId, keepPosition = false) {
        const payload = await api('/v1/messages/' + encodeURIComponent(username));
        if (requestId !== activeRequest || username.toLowerCase() !== activeUser.toLowerCase()) return null;
        const partner = payload.partner || {};
        partnerEl.innerHTML = `<button type="button" class="btn btn-sm btn-outline-secondary message-mobile-back d-none" id="message-mobile-back" aria-label="Back to inbox"><i class="bi bi-arrow-left"></i></button><img class="message-partner-avatar" src="${esc(partner.avatar_url || '')}" alt="" data-ogi-fallback><div class="min-w-0"><div class="fw-semibold">${esc(partner.display_name || username)}</div><a class="small text-secondary" href="/ui/user/${encodeURIComponent(username)}">@${esc(username)}</a></div>`;
        renderMessages(payload.messages || [], keepPosition);
        return payload;
      }
      async function openThread(username, updateUrl = true) {
        if (!username || username.toLowerCase() === myUsername.toLowerCase()) return;
        if (activeUser && activeUser.toLowerCase() !== username.toLowerCase()) clearReplyTarget();
        activeUser = username;
        document.querySelector('.messages-shell')?.classList.add('mobile-thread-open');
        const requestId = ++activeRequest;
        lastMessagesSignature = '';
        emptyEl.classList.add('d-none'); activeEl.classList.remove('d-none');
        feedEl.innerHTML = '<div class="text-secondary small">Loading messages…</div>';
        if (updateUrl) history.replaceState(null, '', '/messages?to=' + encodeURIComponent(username));
        await fetchActiveThread(username, requestId, false);
        if (requestId !== activeRequest) return;
        await loadThreads();
        statusEl.textContent = '';
      }
      async function refreshActiveThread() {
        if (!activeUser || refreshInProgress || document.hidden) return;
        refreshInProgress = true;
        const username = activeUser;
        const requestId = activeRequest;
        try {
          await fetchActiveThread(username, requestId, true);
          await loadThreads();
        } finally { refreshInProgress = false; }
      }
      threadsEl.addEventListener('click', event => {
        const button = event.target.closest('[data-user]');
        if (button) openThread(button.dataset.user).catch(error => { statusEl.textContent = error.message; });
      });
      feedEl.addEventListener('click', event => {
        const button = event.target.closest('[data-reply-to]');
        if (!button) return;
        const message = currentMessages.find(item => Number(item.id) === Number(button.dataset.replyTo));
        setReplyTarget(message);
      });
      document.getElementById('message-reply-cancel').addEventListener('click', clearReplyTarget);
      const messageCounter = document.getElementById('message-counter');
      const fitMessageInput = () => {
        bodyEl.style.height = 'auto';
        bodyEl.style.height = Math.min(bodyEl.scrollHeight, 220) + 'px';
        if (messageCounter) messageCounter.textContent = bodyEl.value.length.toLocaleString() + ' / 5,000';
      };
      bodyEl.addEventListener('input', fitMessageInput);
      document.getElementById('messages-search').addEventListener('input', paintThreads);
      const messagePreview=document.getElementById('message-preview');
      async function renderMessagePreview(){const text=bodyEl.value; if(!text.trim()){messagePreview.innerHTML='<span class="text-secondary small">Nothing to preview.</span>';return;}try{const data=await api('/v1/markdown/preview',{method:'POST',body:JSON.stringify({body:text})});messagePreview.innerHTML=data.html||'';}catch(e){messagePreview.textContent=e.message;}}
      document.querySelectorAll('[data-message-mode]').forEach(button=>button.addEventListener('click',async()=>{const preview=button.dataset.messageMode==='preview';document.querySelectorAll('[data-message-mode]').forEach(x=>x.classList.toggle('active',x===button));bodyEl.classList.toggle('d-none',preview);messagePreview.classList.toggle('d-none',!preview);if(preview)await renderMessagePreview();}));
      bodyEl.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
          event.preventDefault();
          if (typeof form.requestSubmit === 'function') form.requestSubmit();
          else document.getElementById('message-send').click();
        }
      });
      form.addEventListener('submit', async event => {
        event.preventDefault();
        const content = bodyEl.value.trim();
        if (!activeUser || !content) return;
        const button = document.getElementById('message-send');
        button.disabled = true; statusEl.textContent = 'Sending…';
        try {
          const sendData = {body:content};
          if (replyTarget && replyTarget.id) sendData.reply_to_id = replyTarget.id;
          await api('/v1/messages/' + encodeURIComponent(activeUser), {method:'POST',body:JSON.stringify(sendData)});
          bodyEl.value = ''; fitMessageInput(); clearReplyTarget(); await openThread(activeUser, false);
        } catch (error) { statusEl.textContent = error.message; }
        finally { button.disabled = false; }
      });
      document.getElementById('messages-refresh').addEventListener('click', async () => {
        const button = document.getElementById('messages-refresh'); button.disabled = true;
        try { await loadThreads(); if (activeUser) await openThread(activeUser, false); }
        catch (error) { statusEl.textContent = error.message; }
        finally { button.disabled = false; }
      });
      loadThreads().then(() => { if (initialTarget) openThread(initialTarget, false).catch(error => { emptyEl.classList.remove('d-none'); activeEl.classList.add('d-none'); emptyEl.textContent = error.message; }); }).catch(error => { threadsEl.innerHTML = `<div class="p-3 text-danger small">${esc(error.message)}</div>`; });
      const refreshChat = () => activeUser ? refreshActiveThread() : loadThreads();
      window.setInterval(() => { if (!document.hidden) refreshChat().catch(() => {}); }, 5000);
      document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshChat().catch(() => {}); });
      window.addEventListener('focus', () => refreshChat().catch(() => {}));
    })();
    </script>
    <?php
    ui_footer();
}


function render_notifications() {
    $user = current_user();
    if (!$user) { header('Location: /login'); exit; }
    ui_header('Notifications - Open Geode Index', 'Your Open Geode Index notifications.');
    ?>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <div><h2 class="h3 mb-1">Notifications</h2><div class="small text-secondary">Activity related to your profile, comments and messages.</div></div>
      <div class="d-flex gap-2"><button class="btn btn-sm btn-outline-light" id="notifications-enable" type="button"><i class="bi bi-bell me-1"></i>Enable desktop alerts</button><button class="btn btn-sm btn-outline-light" id="notifications-read-all" type="button">Mark all read</button></div>
    </div>
    <div id="notifications-status" class="small text-secondary mb-2" role="status"></div>
    <div id="notifications-list"><div class="text-secondary">Loading notifications…</div></div>
    <style>
      .notification-row{display:flex;gap:12px;align-items:flex-start;padding:13px 14px;border-bottom:1px solid var(--bs-border-color);text-decoration:none;color:inherit;}
      .notification-row:first-child{border-top:1px solid var(--bs-border-color);}
      .notification-row.unread{background:rgba(13,110,253,.075);}
      .notification-icon{width:34px;height:34px;flex:0 0 34px;display:grid;place-items:center;border-radius:5px;background:var(--bs-secondary-bg);}
      .notification-visual{overflow:hidden;border:1px solid var(--bs-border-color);}.notification-visual img{width:100%;height:100%;object-fit:cover;}
      .notification-row:hover{background:rgba(255,255,255,.045);}
    </style>
    <script>
    (() => {
      const csrf = <?=json_encode(CSRF_TOKEN)?>;
      const list = document.getElementById('notifications-list');
      const status = document.getElementById('notifications-status');
      const esc = v => { const e=document.createElement('div'); e.textContent=v==null?'':String(v); return e.innerHTML; };
      const stamp = v => { const d=v?new Date(v):null; return d&&!isNaN(d)?d.toLocaleString():''; };
      let seen = new Set();
      async function load(announce=false) {
        const r=await fetch('/v1/notifications',{headers:{'Accept':'application/json','Cache-Control':'no-store'}}); const d=await window.ogiReadResponse(r); if(!r.ok||d.error) throw new Error(d.error||'Could not load notifications');
        const rows=d.payload?.data||[]; const badge=document.getElementById('nav-notification-count');
        if(badge){const n=Number(d.payload?.unread_count||0);badge.textContent=n>99?'99+':String(n);badge.classList.toggle('d-none',n<1);}
        if(announce && 'Notification' in window && Notification.permission==='granted') rows.filter(x=>!x.read_at&&!seen.has(String(x.id))).forEach(x=>{ if(seen.size) new Notification(x.title||'Open Geode Index',{body:x.body||'',icon:x.icon_url||x.actor_avatar_url||<?=json_encode(ICON_URL)?>,tag:'ogi-'+x.id}); });
        rows.forEach(x=>seen.add(String(x.id)));
        list.innerHTML=rows.length?rows.map(x=>`<a class="notification-row ${x.read_at?'':'unread'}" href="${esc(x.url||'/notifications')}" data-notification="${Number(x.id)}"><span class="notification-icon notification-visual">${x.icon_url?`<img src="${esc(x.icon_url)}" alt="" loading="lazy" data-ogi-fallback>`:`<i class="bi ${x.type==='message'?'bi-chat-dots':x.type==='reaction'?'bi-heart':x.type==='reply'?'bi-reply':'bi-chat-square-text'}"></i>`}</span><span class="flex-grow-1 min-w-0"><span class="d-flex justify-content-between gap-2"><b>${esc(x.title)}</b><small class="text-secondary text-nowrap">${esc(stamp(x.created_at))}</small></span><span class="d-block small text-secondary">${esc(x.body||'')}</span></span>${x.read_at?'':'<span class="badge text-bg-primary">New</span>'}</a>`).join(''):'<div class="card p-4 text-center text-secondary">You have no notifications yet.</div>';
      }
      async function mark(id) { const r=await fetch('/v1/notifications/read',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf,'Accept':'application/json'},body:JSON.stringify(id?{id}:{all:true})});const d=await window.ogiReadResponse(r);if(!r.ok||d.error)throw new Error(d.error||'Could not update notifications'); }
      list.addEventListener('click',async e=>{const row=e.target.closest('[data-notification]');if(!row)return;e.preventDefault();const href=row.href;try{await mark(Number(row.dataset.notification));}catch(_){}window.location.href=href; });
      document.getElementById('notifications-read-all').addEventListener('click',async()=>{try{await mark(0);await load();status.textContent='All notifications marked as read.';}catch(e){status.textContent=e.message;}});
      document.getElementById('notifications-enable').addEventListener('click',async()=>{if(!('Notification'in window)){status.textContent='Desktop notifications are not supported by this browser.';return;}const permission=await Notification.requestPermission();status.textContent=permission==='granted'?'Desktop alerts enabled while this page is open.':'Notification permission was not granted.';});
      load().then(()=>{window.setInterval(()=>load(true).catch(()=>{}),30000);}).catch(e=>{list.innerHTML=`<div class="alert alert-danger">${esc(e.message)}</div>`;});
    })();
    </script>
    <?php
    ui_footer();
}


function render_user_profile($username) {
    if (!preg_match('/^[A-Za-z0-9-]{1,39}$/', (string)$username)) { http_response_code(404); echo '<h1>User not found</h1>'; return; }
    $viewer = current_user();
    $is_owner = $viewer !== null && strcasecmp($viewer, $username) === 0;
    $profile_meta = null;
    $profile_devs = db_read('developers.php');
    if (is_array($profile_devs)) foreach ($profile_devs as $profile_dev) if (is_array($profile_dev) && strcasecmp((string)($profile_dev['username'] ?? ''), $username) === 0) { $profile_meta = $profile_dev; break; }
    $profile_name = trim((string)($profile_meta['display_name'] ?? '')) ?: $username;
    $profile_description = trim((string)($profile_meta['bio'] ?? ''));
    if ($profile_description === '') $profile_description = 'GitHub developer profile and Geode projects by @' . $username . '.';
    $profile_description = function_exists('mb_substr') ? mb_substr($profile_description, 0, 280, 'UTF-8') : substr($profile_description, 0, 280);
    $profile_icon = 'https://github.com/' . rawurlencode($username) . '.png?size=512';
    ui_header($profile_name . ' (@' . $username . ') · Open Geode Index', $profile_description, $profile_icon);
    ?>
    <style>
        .profile-hero{border:1px solid var(--bs-border-color);border-radius:6px;padding:16px;background:rgba(255,255,255,.02);}
        .profile-avatar{width:96px;height:96px;object-fit:cover;border-radius:6px;border:0;}
        .profile-stat{border:1px solid var(--bs-border-color);border-radius:6px;padding:12px;height:100%;}
        .profile-project{display:block;border:1px solid var(--bs-border-color);border-radius:6px;padding:12px;height:100%;transition:border-color .15s;}
        .profile-project:hover{border-color:#8b949e;background:#161b22;filter:none;}
        #profile-projects{max-height:42vh;overflow:auto;padding-right:0;}
        .profile-comments{max-height:42vh;overflow:auto;padding-right:0;}
        .profile-comment{padding:12px;border:1px solid var(--bs-border-color);border-radius:6px;margin-bottom:8px;}
        .profile-comment-body{line-height:1.5;overflow-wrap:anywhere;}
        .profile-project img{width:48px;height:48px;flex:0 0 48px;object-fit:contain;}
        .profile-project-description{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}
        .profile-tenure-badge{display:inline-flex;align-items:center;gap:.35rem;padding:.24rem .55rem;border:1px solid rgba(255,193,7,.3);border-radius:999px;background:rgba(255,193,7,.07);color:#f6d987;font-size:.72rem;font-weight:600;line-height:1.2;white-space:nowrap;}
    </style>
    <div id="profile-loading" class="text-secondary">Loading GitHub profile…</div>
    <div id="profile-error" class="alert alert-danger d-none"></div>
    <div id="profile-content" class="d-none">
        <section class="profile-hero mb-3"><div class="d-flex flex-wrap gap-3 align-items-center"><img id="profile-avatar" class="profile-avatar" alt="" data-ogi-fallback><div class="flex-grow-1"><div class="d-flex flex-wrap gap-2 align-items-center"><h2 id="profile-name" class="mb-0"></h2><span id="profile-verified" class="badge text-bg-success d-none">Verified</span><span id="profile-admin" class="badge text-bg-danger d-none">Admin</span></div><div id="profile-username" class="text-secondary"></div><div id="profile-status" class="mt-2"></div><p id="profile-bio" class="mt-2 mb-1"></p><div id="profile-links" class="d-flex flex-wrap gap-3 small mt-2"></div></div><div id="profile-edit-button"></div></div></section>
        <div class="row g-2 mb-4" id="profile-stats"></div>
        <div class="row g-4"><section class="col-lg-8"><div class="d-flex justify-content-between align-items-center mb-2"><h3 class="h4 mb-0">Projects</h3><span id="profile-project-count" class="small text-secondary"></span></div><div id="profile-projects" class="row g-2"></div><section class="mt-4"><div class="d-flex justify-content-between align-items-center mb-2"><h3 class="h4 mb-0">Comments</h3><span id="profile-comment-count" class="small text-secondary"></span></div><div id="profile-comments" class="profile-comments"><div class="text-secondary small">Loading comments…</div></div></section></section><aside class="col-lg-4"><div class="card p-3 mb-3"><h4 class="h6">GitHub activity</h4><div id="github-details" class="small"></div></div><div class="card p-3"><h4 class="h6">Index membership</h4><div id="index-details" class="small"></div></div></aside></div>
    </div>
    <?php if ($is_owner): ?>
    <div class="modal fade" id="profile-edit-modal" tabindex="-1" aria-labelledby="profile-edit-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><form id="profile-edit-form"><div class="modal-header"><h5 class="modal-title" id="profile-edit-title">Edit public profile</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><label class="form-label">Display name</label><input class="form-control mb-2" name="display_name" maxlength="128"><label class="form-label">Bio</label><textarea class="form-control mb-2" name="bio" rows="3" maxlength="500"></textarea><label class="form-label">Status</label><input class="form-control mb-2" name="status" maxlength="100" placeholder="What are you working on?"><label class="form-label">Location</label><input class="form-control mb-2" name="location" maxlength="100"><label class="form-label">Website</label><input class="form-control" name="website" type="url" placeholder="https://example.com"></div><div class="modal-footer"><span id="profile-edit-status" class="small text-secondary me-auto"></span><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save profile</button></div></form></div></div></div>
    <?php endif; ?>
    <script>
    (() => {
        const username = <?=json_encode($username)?>;
        const own = <?=json_encode($is_owner)?>;
        const signedIn = <?=json_encode($viewer !== null)?>;
        const csrf = <?=json_encode(CSRF_TOKEN)?>;
        const esc = v => { const d = document.createElement('div'); d.textContent = v == null ? '' : String(v); return d.innerHTML; };
        const date = v => { const d = v ? new Date(v) : null; return d && !isNaN(d) ? d.toLocaleDateString() : '—'; };
        const safeUrl = value => { try { const u = new URL(value); return ['http:','https:'].includes(u.protocol) ? u.href : ''; } catch (_) { return ''; } };
        const githubLink = (url, label) => { const safe = safeUrl(url); return safe ? `<a href="${esc(safe)}" target="_blank" rel="noopener noreferrer">${esc(label)}</a>` : ''; };
        let payload = null;
        async function load() {
            try {
                const r = await fetch('/v1/users/' + encodeURIComponent(username)); const d = await window.ogiReadResponse(r); if (!r.ok || d.error) throw new Error(d.error || 'Profile unavailable'); payload = d.payload;
                const u = payload.developer || {}, g = payload.github || {}, s = payload.stats || {};
                document.getElementById('profile-loading').classList.add('d-none'); document.getElementById('profile-content').classList.remove('d-none');
                document.title = (u.display_name || username) + ' · Open Geode Index';
                document.getElementById('profile-avatar').src = g.avatar_url || `https://github.com/${encodeURIComponent(username)}.png`;
                document.getElementById('profile-name').textContent = u.display_name || g.name || username;
                document.getElementById('profile-username').textContent = '@' + username;
                document.getElementById('profile-bio').textContent = u.bio || g.bio || '';
                document.getElementById('profile-status').textContent = u.status ? '✦ ' + u.status : '';
                document.getElementById('profile-verified').classList.toggle('d-none', !u.verified);
                document.getElementById('profile-admin').classList.toggle('d-none', !u.admin);
                const links = [githubLink(g.html_url || `https://github.com/${username}`, 'GitHub'), githubLink(u.website || g.blog, 'Website'), g.twitter_username ? githubLink('https://twitter.com/' + encodeURIComponent(g.twitter_username), 'Twitter / X') : ''].filter(Boolean);
                document.getElementById('profile-links').innerHTML = links.join('');
                document.getElementById('profile-stats').innerHTML = [['Projects',s.mods || 0],['Downloads',Number(s.downloads || 0).toLocaleString()],['Comments',s.comments || 0],['GitHub followers',g.followers ?? '—']].map(x => `<div class="col-6 col-lg-3"><div class="profile-stat"><div class="small text-secondary">${esc(x[0])}</div><div class="fs-3 fw-semibold">${esc(x[1])}</div></div></div>`).join('');
                const projects = payload.mods || []; document.getElementById('profile-project-count').textContent = projects.length + ' listed';
                document.getElementById('profile-projects').innerHTML = projects.length ? projects.map(m => `<div class="col-12"><a href="/ui/mod/${encodeURIComponent(m.id)}" class="profile-project text-decoration-none text-body d-flex gap-3"><img src="${esc(m.logo_url || '')}" alt="" data-ogi-fallback><div class="flex-grow-1 min-w-0"><div class="fw-semibold">${esc(m.name || m.id)}</div><code class="small">${esc(m.id)}</code><div class="small text-secondary">${esc(m.role)} · ${Number(m.download_count || 0).toLocaleString()} downloads · Updated ${esc(date(m.updated_at))}</div><div class="small text-secondary mt-1 profile-project-description">${esc(m.description || '')}</div></div></a></div>`).join('') : '<div class="col-12 text-secondary">No indexed projects yet.</div>';
                const userComments = payload.comments || []; document.getElementById('profile-comment-count').textContent = `${Number(s.comments || 0)} total`;
                document.getElementById('profile-comments').innerHTML = userComments.length ? userComments.map(c => `<article class="profile-comment"><div class="d-flex justify-content-between flex-wrap gap-2"><a class="fw-semibold text-decoration-none" href="/ui/mod/${encodeURIComponent(c.mod_id)}#community-comments">${esc(c.mod_name || c.mod_id)}</a><span class="small text-secondary">${esc(date(c.created_at))}${c.updated_at ? ' · edited' : ''}</span></div><div class="profile-comment-body mt-2">${c.body_html || esc(c.body).replace(/\n/g,'<br>')}</div></article>`).join('') : '<div class="text-secondary small">No comments yet.</div>';
                document.getElementById('github-details').innerHTML = `<div class="d-flex justify-content-between py-1"><span>Public repositories</span><b>${esc(g.public_repos ?? '—')}</b></div><div class="d-flex justify-content-between py-1"><span>Public gists</span><b>${esc(g.public_gists ?? '—')}</b></div><div class="d-flex justify-content-between py-1"><span>Following</span><b>${esc(g.following ?? '—')}</b></div><div class="d-flex justify-content-between py-1"><span>GitHub since</span><b>${esc(date(g.created_at))}</b></div>${g.company ? `<div class="py-1 text-secondary">${esc(g.company)}</div>` : ''}${u.location || g.location ? `<div class="py-1 text-secondary"><i class="bi bi-geo-alt"></i> ${esc(u.location || g.location)}</div>` : ''}`;
                const joinedAt = u.created_at ? new Date(u.created_at) : null;
                const joinedValid = joinedAt && !Number.isNaN(joinedAt.getTime());
                const joinedLabel = joinedValid ? joinedAt.toLocaleDateString() : '';
                const membership = joinedValid
                    ? `<div class="py-1 small text-secondary">Member since: ${esc(joinedLabel)}</div>`
                    : `<div class="d-flex align-items-center gap-2 py-1"><span class="profile-tenure-badge" title="Registered before profile registration dates were introduced"><i class="bi bi-hourglass-split"></i> Old-timer</span></div><div class="small text-secondary pb-1">Registered before profile dates were introduced</div>`;
                document.getElementById('index-details').innerHTML = `${membership}<div class="py-1">Comments: <b>${esc(s.comments || 0)}</b></div><div class="py-1">Last comment: <b>${esc(date(payload.last_comment_at))}</b></div>`;
                if (own) {
                    document.getElementById('profile-edit-button').innerHTML = '<button class="btn btn-outline-light btn-sm" data-bs-toggle="modal" data-bs-target="#profile-edit-modal"><i class="bi bi-pencil me-1"></i>Edit profile</button>';
                    const f = document.getElementById('profile-edit-form'); ['display_name','bio','status','location','website'].forEach(k => f.elements[k].value = u[k] || '');
                } else if (signedIn) {
                    document.getElementById('profile-edit-button').innerHTML = `<a class="btn btn-outline-light btn-sm" href="/messages?to=${encodeURIComponent(username)}"><i class="bi bi-chat-dots me-1"></i>Message</a>`;
                }
            } catch (error) { document.getElementById('profile-loading').classList.add('d-none'); const e = document.getElementById('profile-error'); e.textContent = error.message; e.classList.remove('d-none'); }
        }
        const form = document.getElementById('profile-edit-form');
        if (form) form.addEventListener('submit', async event => {
            event.preventDefault();
            const status = document.getElementById('profile-edit-status');
            const button = form.querySelector('button[type="submit"]') || form.querySelector('button:not([type]),button');
            if (!button) { status.textContent = 'Save button is unavailable. Reload the page and try again.'; return; }
            if (button.disabled) return;
            button.disabled = true;
            status.classList.remove('text-danger', 'text-success');
            status.classList.add('text-secondary');
            status.textContent = 'Saving…';
            const body = Object.fromEntries(new FormData(form).entries());
            try {
                const response = await fetch('/v1/me', {
                    method: 'PUT',
                    credentials: 'same-origin',
                    headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf, 'Accept': 'application/json'},
                    body: JSON.stringify(body)
                });
                const data = await window.ogiReadResponse(response);
                if (data.error) throw new Error(data.error);
                if (!data.payload || typeof data.payload !== 'object') throw new Error('The server did not confirm that the profile was saved. Please reload and check your changes.');
                const modalEl = document.getElementById('profile-edit-modal');
                if (window.bootstrap && bootstrap.Modal && modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                status.classList.remove('text-secondary', 'text-danger');
                status.classList.add('text-success');
                status.textContent = 'Saved successfully.';
                await load();
            } catch (error) {
                status.classList.remove('text-secondary', 'text-success');
                status.classList.add('text-danger');
                status.textContent = error && error.message ? error.message : 'Could not save profile. Please try again.';
            } finally {
                button.disabled = false;
            }
        });
        load();
    })();
    </script>
    <?php
    ui_footer();
}


function handle_login() {
    // Keep the page the visitor was trying to reach before starting GitHub OAuth.
    if (current_user()) {
        $target = safe_local_return_path((string)($_GET['return'] ?? ($_SESSION['ogi_return_to'] ?? '/ui')), '/ui');
        header('Location: ' . $target, true, 303);
        exit;
    }
    $requested = safe_local_return_path((string)($_GET['return'] ?? ''), '');
    if ($requested !== '') $_SESSION['ogi_return_to'] = $requested;
    elseif (empty($_SESSION['ogi_return_to'])) $_SESSION['ogi_return_to'] = '/ui';
    // Browser-side: redirect to GitHub OAuth
    if (empty(CLIENT_ID)) {
        render_oauth_error('Configuration error', 'CLIENT_ID is not defined in _config.php', ['file' => '_config.php']);
        return;
    }
    $state = bin2hex(random_bytes(32));
    list($verifier, $challenge) = github_oauth_pkce_pair();
    $_SESSION['oauth_state'] = $state;
    $_SESSION['oauth_code_verifier'] = $verifier;
    $redirect = github_callback_url();
    $params = http_build_query(['client_id' => CLIENT_ID, 'redirect_uri' => $redirect, 'scope' => 'read:user', 'state' => $state, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256']);
    header('Location: https://github.com/login/oauth/authorize?' . $params);
    exit;
}


function handle_callback() {
    // GET callback from GitHub — same as POST API but with GET params
    api_login_callback();
}


function handle_logout() {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: /ui');
    exit;
}
