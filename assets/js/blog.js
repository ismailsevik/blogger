/* Public Blog Interactions: Mobile Menu, Lightbox, Comments, Share Icons, TOC, Countdown, AJAX Forms */
(function () {
  'use strict';

  // Mobile Menu Toggle
  const menuBtn = document.getElementById('mobileMenuBtn');
  const nav = document.getElementById('blogNav');
  if (menuBtn && nav) {
    menuBtn.addEventListener('click', () => nav.classList.toggle('open'));
  }

  // Image Lightbox
  if (document.body.dataset.lightbox === '1') {
    const lb = document.getElementById('lightbox');
    const lbImg = document.getElementById('lightboxImg');
    const lbClose = document.getElementById('lightboxClose');
    document.querySelectorAll('.post-body img').forEach((img) => {
      img.addEventListener('click', (e) => {
        e.preventDefault();
        if (!lb || !lbImg) return;
        lbImg.src = img.src;
        lb.classList.add('open');
        lb.setAttribute('aria-hidden', 'false');
      });
    });
    const closeLb = () => {
      if (!lb) return;
      lb.classList.remove('open');
      lb.setAttribute('aria-hidden', 'true');
    };
    if (lbClose) lbClose.addEventListener('click', closeLb);
    if (lb) lb.addEventListener('click', (e) => { if (e.target === lb) closeLb(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeLb(); });
  }

  // Safe Blogger runtime stubs so third-party Blogger theme scripts never throw ReferenceError
  if (typeof window._WidgetManager === 'undefined') {
    window._WidgetManager = {
      _Init: function () {},
      _SetDataContext: function () {},
      _RegisterWidget: function () {},
      _GetAllData: function () { return {}; }
    };
  }
  if (typeof window.BLOG_CMT_createIframe === 'undefined') {
    window.BLOG_CMT_createIframe = function () {};
  }

  // Threaded Comment Reply (works on built-in themes AND all Blogger XML themes: iMagz, Median UI, Fletro, JetTheme, Contempo, etc.)
  const cmWrapEl = document.getElementById('shbCommentFormWrap');
  const parentInput = document.getElementById('replyParentId');
  const notice = document.getElementById('replyNotice');
  const noticeText = document.getElementById('replyNoticeText');
  const cancelBtn = document.getElementById('cancelReplyBtn');
  const form = document.getElementById('shbCommentForm') || (cmWrapEl ? cmWrapEl.querySelector('form') : null);

  const openCommentDrawerIfNeeded = () => {
    const chk = document.getElementById('forComments') || document.querySelector('input.cmSh[type="checkbox"]');
    if (chk && !chk.checked) {
      chk.checked = true;
      chk.dispatchEvent(new Event('change', { bubbles: true }));
    }
  };

  // Auto-open collapsed comment drawers (e.g. iMagz/Median UI popup) after comment submission or #comments hash
  if (/[?&]comment=(ok|pending)\b/i.test(window.location.search) || /^#(comments|commentForm|c\d+)/i.test(window.location.hash) || document.querySelector('.shb-cm-alert')) {
    openCommentDrawerIfNeeded();
  }

  const activateReply = (replyId, replyName) => {
    if (!parentInput) return;
    parentInput.value = String(replyId || '0');
    if (notice && noticeText) {
      noticeText.textContent = (replyName || 'Yorum') + ' kullanıcısına yanıt veriyorsunuz';
      notice.hidden = false;
      notice.style.display = 'flex';
    }
    openCommentDrawerIfNeeded();
    if (form) {
      form.scrollIntoView({ behavior: 'smooth', block: 'center' });
      const ta = form.querySelector('textarea[name="content"]');
      if (ta) setTimeout(() => ta.focus(), 250);
    }
  };

  document.querySelectorAll('.reply-btn, [data-reply-id], .cmR, a.comment-reply, [o="r"]').forEach((btn) => {
    btn.addEventListener('click', (e) => {
      if (!parentInput) return;
      const cid = btn.getAttribute('data-reply-id')
        || btn.getAttribute('data-comment-id')
        || btn.getAttribute('data-c')
        || ((btn.closest('[id^="c"]') || {}).id || '').replace(/^c/i, '');
      if (!cid || !/^\d+$/.test(cid)) return;
      e.preventDefault();
      let author = btn.getAttribute('data-reply-name') || '';
      if (!author) {
        const box = btn.closest('.comment, .cmLi, li, .comment-block');
        const nameEl = box ? box.querySelector('cite, .user, .cmHr .n, .comment-author, [itemprop="name"]') : null;
        author = nameEl ? nameEl.textContent.trim() : 'Yorum';
      }
      activateReply(cid, author);
    });
  });

  if (cancelBtn && parentInput && notice) {
    cancelBtn.addEventListener('click', () => {
      parentInput.value = '0';
      notice.hidden = true;
      notice.style.display = 'none';
    });
  }

  // Graceful lazy-image fallback for Blogger themes (iMagz, Median UI, Fletro, JetTheme, Sora, Way2Themes)
  setTimeout(() => {
    document.querySelectorAll('img[data-src]').forEach((img) => {
      const ds = (img.getAttribute('data-src') || '').trim();
      const cur = (img.getAttribute('src') || '').trim();
      if (ds && (!cur || cur.startsWith('data:image/'))) {
        img.setAttribute('src', ds);
        img.classList.remove('lazy');
        img.classList.add('lazyloaded');
      }
    });
    document.querySelectorAll('[data-style]').forEach((el) => {
      const dst = (el.getAttribute('data-style') || '').trim();
      if (dst && !el.style.backgroundImage) {
        const existing = el.getAttribute('style') || '';
        el.setAttribute('style', existing ? (existing + ';' + dst) : dst);
        el.classList.remove('lazy');
        el.classList.add('lazyloaded');
      }
    });
  }, 650);

  // Comment Method Selector (works for Admin, Author, Subscriber & Guests)
  const methodSel = document.getElementById('commentMethodSel');
  if (methodSel) {
    const fieldsGrid = document.getElementById('commentFieldsGrid');
    const nameEl = fieldsGrid ? fieldsGrid.querySelector('[data-cm-field="name"]') : null;
    const emailEl = fieldsGrid ? fieldsGrid.querySelector('[data-cm-field="email"]') : null;
    const urlEl = fieldsGrid ? fieldsGrid.querySelector('[data-cm-field="url"]') : null;
    const contactHint = document.getElementById('commentContactHint');
    const anonHint = document.getElementById('commentAnonHint');
    const avBox = document.getElementById('shbCmAvatar');
    const subEditLink = document.getElementById('shbCmSubEditLink');

    const applyMethod = () => {
      const val = methodSel.value;
      if (val === 'login') {
        const opt = methodSel.options[methodSel.selectedIndex];
        const loginUrl = opt && opt.dataset ? opt.dataset.loginUrl : '/admin/';
        window.location.href = loginUrl || '/admin/';
        return;
      }
      if (val === 'subscriber_profile') {
        const opt = methodSel.options[methodSel.selectedIndex];
        const profUrl = opt && opt.dataset ? opt.dataset.profileUrl : '?subscriber_profile=1';
        window.location.href = profUrl || '?subscriber_profile=1';
        return;
      }
      if (subEditLink) subEditLink.style.display = (val === 'subscriber') ? 'inline-flex' : 'none';
      if (val === 'account') {
        if (fieldsGrid) {
          fieldsGrid.hidden = true;
          fieldsGrid.style.display = 'none';
          fieldsGrid.classList.remove('shb-cm-fields-1', 'shb-cm-fields-contact');
        }
        if (nameEl) { nameEl.required = false; nameEl.disabled = true; nameEl.style.display = 'none'; }
        if (emailEl) { emailEl.required = false; emailEl.disabled = true; emailEl.style.display = 'none'; }
        if (urlEl) { urlEl.required = false; urlEl.disabled = true; urlEl.style.display = 'none'; }
        if (contactHint) contactHint.style.display = 'none';
        if (anonHint) anonHint.style.display = 'none';
        if (avBox && avBox.dataset.accountAv) avBox.innerHTML = avBox.dataset.accountAv;
      } else if (val === 'subscriber') {
        if (fieldsGrid) {
          fieldsGrid.hidden = false;
          fieldsGrid.style.display = 'grid';
          fieldsGrid.classList.add('shb-cm-fields-1');
          fieldsGrid.classList.remove('shb-cm-fields-contact');
        }
        if (nameEl) {
          nameEl.disabled = false;
          nameEl.required = true;
          nameEl.style.display = 'block';
          if (!nameEl.value && nameEl.dataset.subName) nameEl.value = nameEl.dataset.subName;
        }
        if (emailEl) { emailEl.required = false; emailEl.disabled = true; emailEl.style.display = 'none'; }
        if (urlEl) { urlEl.required = false; urlEl.disabled = true; urlEl.style.display = 'none'; }
        if (contactHint) contactHint.style.display = 'none';
        if (anonHint) anonHint.style.display = 'none';
        if (avBox && avBox.dataset.subAv) avBox.innerHTML = avBox.dataset.subAv;
      } else if (val === 'anonymous') {
        if (fieldsGrid) {
          fieldsGrid.hidden = true;
          fieldsGrid.style.display = 'none';
          fieldsGrid.classList.remove('shb-cm-fields-1', 'shb-cm-fields-contact');
        }
        if (nameEl) { nameEl.required = false; nameEl.disabled = true; nameEl.style.display = 'none'; }
        if (emailEl) { emailEl.required = false; emailEl.disabled = true; emailEl.style.display = 'none'; }
        if (urlEl) { urlEl.required = false; urlEl.disabled = true; urlEl.style.display = 'none'; }
        if (contactHint) contactHint.style.display = 'none';
        if (anonHint) anonHint.style.display = 'block';
        if (avBox) avBox.textContent = 'İ';
      } else {
        if (fieldsGrid) {
          fieldsGrid.hidden = false;
          fieldsGrid.style.display = 'grid';
          fieldsGrid.classList.remove('shb-cm-fields-1');
          fieldsGrid.classList.add('shb-cm-fields-contact');
        }
        if (nameEl) { nameEl.disabled = false; nameEl.required = true; nameEl.style.display = 'block'; }
        if (emailEl) { emailEl.disabled = false; emailEl.required = false; emailEl.style.display = 'block'; }
        if (urlEl) { urlEl.disabled = false; urlEl.required = false; urlEl.style.display = 'block'; }
        if (contactHint) contactHint.style.display = 'block';
        if (anonHint) anonHint.style.display = 'none';
        if (avBox) avBox.textContent = (nameEl && nameEl.value.trim()) ? nameEl.value.trim()[0].toUpperCase() : 'Y';
      }
    };
    methodSel.addEventListener('change', applyMethod);
    applyMethod();
  }

  // Interactive Dribbble-style Comment Composer Micro-Interactions
  const cmWrap = document.getElementById('shbCommentFormWrap');
  if (cmWrap) {
    const surface = document.getElementById('shbCmSurface');
    const ta = document.getElementById('shbCmTextarea');
    const counter = document.getElementById('shbCmCounter');
    const submitBtn = document.getElementById('shbCmSubmit');
    const avatarEl = document.getElementById('shbCmAvatar');
    const nameInput = cmWrap.querySelector('[data-cm-field="name"]');
    const emojiBtn = document.getElementById('shbCmEmojiBtn');
    const emojiPop = document.getElementById('shbCmEmojiPop');

    const updateComposerState = () => {
      if (!ta) return;
      const len = ta.value.length;
      if (counter) counter.textContent = len + ' / 4000';
      if (submitBtn) submitBtn.classList.toggle('is-ready', ta.value.trim().length > 0);
      ta.style.height = 'auto';
      ta.style.height = Math.min(280, Math.max(76, ta.scrollHeight)) + 'px';
    };

    if (ta) {
      ta.addEventListener('input', updateComposerState);
      ta.addEventListener('focus', () => { if (surface) surface.classList.add('is-focused'); });
      ta.addEventListener('blur', () => { if (surface) surface.classList.remove('is-focused'); });
      updateComposerState();
    }

    if (nameInput && avatarEl) {
      nameInput.addEventListener('input', () => {
        if (methodSel && (methodSel.value === 'account' || methodSel.value === 'subscriber')) return;
        const parts = nameInput.value.trim().split(/\s+/).filter(Boolean);
        avatarEl.textContent = parts.length >= 2
          ? (parts[0][0] + parts[1][0]).toUpperCase()
          : (parts[0] ? parts[0][0].toUpperCase() : 'Y');
      });
    }

    const insertTextAtCaret = (before, after = '') => {
      if (!ta) return;
      const start = ta.selectionStart || 0;
      const end = ta.selectionEnd || 0;
      const sel = ta.value.slice(start, end);
      const rep = before + sel + after;
      ta.value = ta.value.slice(0, start) + rep + ta.value.slice(end);
      const cursor = sel ? (start + rep.length) : (start + before.length);
      ta.focus();
      ta.setSelectionRange(cursor, cursor);
      updateComposerState();
    };

    if (emojiBtn && emojiPop) {
      emojiBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        emojiPop.hidden = !emojiPop.hidden;
      });
      emojiPop.querySelectorAll('.shb-cm-emoji-item').forEach((item) => {
        item.addEventListener('click', (e) => {
          e.stopPropagation();
          insertTextAtCaret(item.dataset.emoji || '');
          emojiPop.hidden = true;
        });
      });
      document.addEventListener('click', (e) => {
        if (!emojiPop.hidden && !emojiPop.contains(e.target) && e.target !== emojiBtn) {
          emojiPop.hidden = true;
        }
      });
    }

    cmWrap.querySelectorAll('[data-cm-fmt]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const fmt = btn.dataset.cmFmt;
        if (fmt === 'bold') insertTextAtCaret('**', '**');
        else if (fmt === 'italic') insertTextAtCaret('*', '*');
        else if (fmt === 'code') insertTextAtCaret('`', '`');
      });
    });

    const linkBtn = document.getElementById('shbCmLinkBtn');
    const linkPop = document.getElementById('shbCmLinkPop');
    const linkUrlIn = document.getElementById('shbCmLinkUrl');
    const linkTextIn = document.getElementById('shbCmLinkText');
    const linkInsertBtn = document.getElementById('shbCmLinkInsert');
    if (linkBtn && linkPop && linkUrlIn && linkInsertBtn) {
      let savedStart = 0;
      let savedEnd = 0;
      linkBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        if (emojiPop) emojiPop.hidden = true;
        const willOpen = linkPop.hidden;
        linkPop.hidden = !willOpen;
        if (willOpen) {
          savedStart = ta ? (ta.selectionStart || 0) : 0;
          savedEnd = ta ? (ta.selectionEnd || 0) : 0;
          const sel = ta ? ta.value.slice(savedStart, savedEnd) : '';
          if (linkTextIn) linkTextIn.value = sel;
          linkUrlIn.value = '';
          setTimeout(() => linkUrlIn.focus(), 30);
        }
      });
      linkPop.addEventListener('click', (e) => e.stopPropagation());
      const doInsertLink = () => {
        let u = linkUrlIn.value.trim();
        if (!u) { linkUrlIn.focus(); return; }
        if (!/^https?:\/\//i.test(u)) u = 'https://' + u;
        const label = (linkTextIn ? linkTextIn.value.trim() : '') || u;
        const md = '[' + label + '](' + u + ')';
        if (ta) {
          ta.value = ta.value.slice(0, savedStart) + md + ta.value.slice(savedEnd);
          const pos = savedStart + md.length;
          ta.focus();
          ta.setSelectionRange(pos, pos);
          updateComposerState();
        }
        linkPop.hidden = true;
      };
      linkInsertBtn.addEventListener('click', doInsertLink);
      [linkUrlIn, linkTextIn].forEach((el) => {
        if (el) el.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); doInsertLink(); } });
      });
      document.addEventListener('click', (e) => {
        if (!linkPop.hidden && !linkPop.contains(e.target) && e.target !== linkBtn) {
          linkPop.hidden = true;
        }
      });
    }

    // Reliable AJAX Comment Submission (avoids KSWEB/Lighttpd 301 POST->GET redirect drops & theme ID collisions)
    if (form) {
      const showCmAlert = (msg, isOk) => {
        let box = cmWrap.querySelector('.shb-cm-alert');
        if (!box) {
          box = document.createElement('div');
          cmWrap.insertBefore(box, form);
        }
        box.className = 'shb-cm-alert ' + (isOk ? 'shb-cm-ok' : 'shb-cm-warn');
        box.textContent = msg;
      };

      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (ta && !ta.value.trim()) {
          showCmAlert('Lütfen yorumunuzu yazın.', false);
          ta.focus();
          return;
        }
        const curMethod = methodSel ? methodSel.value : 'name_contact';
        if (curMethod === 'name_contact' || curMethod === 'name_email' || curMethod === 'name_url') {
          const nmEl = form.querySelector('[data-cm-field="name"]');
          const emEl = form.querySelector('[data-cm-field="email"]');
          const urEl = form.querySelector('[data-cm-field="url"]');
          const nmVal = nmEl ? nmEl.value.trim() : '';
          const emVal = emEl ? emEl.value.trim() : '';
          const urVal = urEl ? urEl.value.trim() : '';
          if (!nmVal) {
            showCmAlert('Lütfen Ad Soyad alanını doldurun.', false);
            if (nmEl) nmEl.focus();
            return;
          }
          if (!emVal && !urVal) {
            showCmAlert('Lütfen E-posta adresi veya Web sitesi alanlarından en az birini doldurun.', false);
            if (emEl) emEl.focus();
            return;
          }
          if (emVal && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emVal)) {
            showCmAlert('Lütfen geçerli bir e-posta adresi girin.', false);
            if (emEl) emEl.focus();
            return;
          }
          if (urVal) {
            const normU = /^https?:\/\//i.test(urVal) ? urVal : ('https://' + urVal);
            let okUrl = false;
            try {
              const uObj = new URL(normU);
              okUrl = (uObj.protocol === 'http:' || uObj.protocol === 'https:') && uObj.hostname.includes('.');
            } catch (_) { okUrl = false; }
            if (!okUrl) {
              showCmAlert('Lütfen geçerli bir web sitesi adresi girin (örn: https://ornek.com).', false);
              if (urEl) urEl.focus();
              return;
            }
          }
        }
        const endpoint = form.getAttribute('data-endpoint') || form.getAttribute('action') || window.location.href;
        const origHtml = submitBtn ? submitBtn.innerHTML : '';
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.textContent = 'Gönderiliyor...';
        }
        try {
          const res = await fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: new FormData(form)
          });
          const raw = await res.text();
          let data = null;
          try { data = JSON.parse(raw); } catch (_) { data = null; }
          if (data && data.ok) {
            showCmAlert(data.message || 'Yorumunuz başarıyla yayınlandı!', true);
            if (ta) { ta.value = ''; updateComposerState(); }
            if (parentInput) parentInput.value = '0';
            if (notice) { notice.hidden = true; notice.style.display = 'none'; }
            const targetUrl = data.redirect || (window.location.pathname + '?comment=ok#comments');
            setTimeout(() => {
              const curFull = window.location.origin + window.location.pathname + window.location.search;
              const tgtBase = new URL(targetUrl, window.location.origin);
              const tgtFull = tgtBase.origin + tgtBase.pathname + tgtBase.search;
              if (tgtFull === curFull) {
                window.location.reload();
              } else {
                window.location.href = targetUrl;
              }
            }, 350);
          } else {
            showCmAlert((data && data.message) ? data.message : ('Yorum gönderilemedi (HTTP ' + res.status + ').'), false);
          }
        } catch (err) {
          showCmAlert('Bağlantı hatası. Lütfen tekrar deneyin.', false);
        } finally {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = origHtml;
          }
        }
      });
    }
  }

  // Copy Link Share Icon Button
  const checkSvg = '<svg viewBox="0 -960 960 960" width="15" height="15"><path fill="currentColor" d="M382-240 154-468l57-57 171 171 367-367 57 57-424 424Z"/></svg>';
  document.querySelectorAll('[data-copy-url]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const url = btn.dataset.copyUrl;
      try {
        await navigator.clipboard.writeText(url);
        const origHtml = btn.innerHTML;
        btn.innerHTML = checkSvg;
        btn.classList.add('copied');
        setTimeout(() => { btn.innerHTML = origHtml; btn.classList.remove('copied'); }, 1800);
      } catch (err) {
        prompt('Bağlantıyı kopyalayın:', url);
      }
    });
  });

  // Table of Contents (TOC) Widget auto-builder
  document.querySelectorAll('[data-toc-list]').forEach((tocList) => {
    const body = document.querySelector('.post-body');
    const widgetBox = tocList.closest('.widget');
    if (!body) {
      if (widgetBox) widgetBox.style.display = 'none';
      return;
    }
    const headings = Array.from(body.querySelectorAll('h2, h3')).filter((h) => !h.closest('.post-inline-widget'));
    if (!headings.length) {
      if (widgetBox) widgetBox.style.display = 'none';
      return;
    }
    tocList.innerHTML = '';
    headings.forEach((h, idx) => {
      if (!h.id) h.id = 'baslik-' + (idx + 1);
      const li = document.createElement('li');
      li.className = h.tagName === 'H3' ? 'toc-item toc-h3' : 'toc-item';
      const a = document.createElement('a');
      a.href = '#' + h.id;
      a.textContent = h.textContent.trim();
      li.appendChild(a);
      tocList.appendChild(li);
    });
  });

  // Countdown Widget Live Ticker
  document.querySelectorAll('[data-countdown-target]').forEach((el) => {
    const raw = (el.dataset.countdownTarget || '').trim();
    const doneMsg = el.dataset.countdownDone || 'Süre doldu!';
    const targetMs = raw ? Date.parse(raw.replace(' ', 'T')) : NaN;
    if (isNaN(targetMs)) return;

    const tick = () => {
      const diff = targetMs - Date.now();
      if (diff <= 0) {
        el.innerHTML = '<div class="countdown-done"></div>';
        el.firstChild.textContent = doneMsg;
        return false;
      }
      const d = Math.floor(diff / 86400000);
      const h = Math.floor((diff % 86400000) / 3600000);
      const m = Math.floor((diff % 3600000) / 60000);
      const s = Math.floor((diff % 60000) / 1000);
      const set = (k, v) => {
        const n = el.querySelector('[data-cd="' + k + '"]');
        if (n) n.textContent = String(v).padStart(2, '0');
      };
      set('d', d); set('h', h); set('m', m); set('s', s);
      return true;
    };
    if (tick()) {
      const iv = setInterval(() => { if (!tick()) clearInterval(iv); }, 1000);
    }
  });

  // Auto-fix YouTube embeds (prevents Error 153 on legacy embeds missing referrerpolicy / allow attributes)
  document.querySelectorAll('.post-body iframe').forEach((ifr) => {
    const src = ifr.getAttribute('src') || '';
    if (/youtube(?:-nocookie)?\.com\/embed\//i.test(src)) {
      let changed = false;
      if (!ifr.getAttribute('referrerpolicy')) {
        ifr.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
        changed = true;
      }
      if (!ifr.getAttribute('allow')) {
        ifr.setAttribute('allow', 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share');
        changed = true;
      }
      if (changed) {
        ifr.setAttribute('src', src);
      }
    }
  });

  // Subscriber-Only Post Email Unlock Gate AJAX Handler
  document.querySelectorAll('.shb-sub-gate-form').forEach((f) => {
    f.addEventListener('submit', async (e) => {
      e.preventDefault();
      const gate = f.closest('.shb-sub-gate');
      const msgEl = gate ? gate.querySelector('.shb-sub-gate-msg') : null;
      const btn = f.querySelector('button[type="submit"]');
      const origTxt = btn ? btn.textContent : '';
      const endpoint = f.getAttribute('data-endpoint') || f.getAttribute('action') || window.location.href;
      if (btn) { btn.disabled = true; btn.textContent = 'Kontrol ediliyor...'; }
      if (msgEl) { msgEl.textContent = ''; msgEl.className = 'shb-sub-gate-msg'; }
      try {
        const res = await fetch(endpoint, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
          body: new FormData(f)
        });
        const raw = await res.text();
        let data = null;
        try { data = JSON.parse(raw); } catch (_) { data = null; }
        if (data && typeof data === 'object') {
          if (msgEl) {
            msgEl.textContent = data.message || (data.ok ? 'Başarılı!' : 'Bir hata oluştu.');
            msgEl.className = 'shb-sub-gate-msg ' + (data.ok ? 'ok' : 'err');
          }
          if (data.ok && data.unlocked) {
            setTimeout(() => { window.location.reload(); }, 400);
          }
        } else if (msgEl) {
          msgEl.textContent = 'Sunucu yanıtı işlenemedi (HTTP ' + res.status + ').';
          msgEl.className = 'shb-sub-gate-msg err';
        }
      } catch (err) {
        if (msgEl) {
          msgEl.textContent = 'Bağlantı hatası. Lütfen tekrar deneyin.';
          msgEl.className = 'shb-sub-gate-msg err';
        }
      } finally {
        if (btn) { btn.disabled = false; btn.textContent = origTxt; }
      }
    });
  });

  // Follow by Email & Contact Form AJAX Handlers
  document.querySelectorAll('.follow-email-form, .contact-form').forEach((f) => {
    f.addEventListener('submit', async (e) => {
      e.preventDefault();
      const msgEl = f.querySelector('.follow-msg');
      const btn = f.querySelector('button[type="submit"], input[type="submit"]');
      const origTxt = btn ? (btn.tagName === 'INPUT' ? btn.value : btn.textContent) : '';
      // IMPORTANT: Never use f.action because <input name="action"> shadows the DOM property!
      const endpoint = f.getAttribute('data-endpoint') || f.getAttribute('action') || window.location.href;
      if (btn) {
        btn.disabled = true;
        if (btn.tagName === 'INPUT') btn.value = 'Gönderiliyor...';
        else btn.textContent = 'Gönderiliyor...';
      }
      if (msgEl) { msgEl.textContent = ''; msgEl.className = 'follow-msg'; }
      try {
        const res = await fetch(endpoint, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
          body: new FormData(f)
        });
        const rawText = await res.text();
        let data = null;
        try {
          data = JSON.parse(rawText);
        } catch (_) {
          data = null;
        }
        if (data && typeof data === 'object') {
          if (msgEl) {
            msgEl.className = 'follow-msg ' + (data.ok ? 'ok' : 'err');
            if (data.ok && data.profile_url) {
              const okSvg = '<svg viewBox="0 -960 960 960" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M382-240 154-468l57-57 171 171 367-367 57 57-424 424Z"/></svg>';
              const camSvg = '<svg viewBox="0 -960 960 960" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M480-260q75 0 127.5-52.5T660-440q0-75-52.5-127.5T480-620q-75 0-127.5 52.5T300-440q0 75 52.5 127.5T480-260Zm0-80q-42 0-71-29t-29-71q0-42 29-71t71-29q42 0 71 29t29 71q0 42-29 71t-71 29ZM160-120q-33 0-56.5-23.5T80-200v-480q0-33 23.5-56.5T160-760h126l74-80h240l74 80h126q33 0 56.5 23.5T880-680v480q0 33-23.5 56.5T800-120H160Z"/></svg>';
              const chevSvg = '<svg viewBox="0 -960 960 960" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M504-480 320-664l56-56 240 240-240 240-56-56 184-184Z"/></svg>';
              msgEl.innerHTML = '';
              const okRow = document.createElement('div');
              okRow.className = 'follow-ok-row';
              okRow.innerHTML = '<span class="follow-ok-ico">' + okSvg + '</span>';
              const txtSpan = document.createElement('span');
              txtSpan.textContent = data.message || 'Başarıyla abone oldunuz!';
              okRow.appendChild(txtSpan);
              const cta = document.createElement('a');
              cta.className = 'follow-prof-cta';
              cta.href = data.profile_url;
              cta.innerHTML = '<span class="follow-prof-ico">' + camSvg + '</span><span class="follow-prof-txt">Profil ve Avatar Ekle</span><span class="follow-prof-chev">' + chevSvg + '</span>';
              msgEl.appendChild(okRow);
              msgEl.appendChild(cta);
            } else {
              msgEl.textContent = data.message || (data.ok ? 'Gönderildi!' : 'Bir hata oluştu.');
            }
          }
          if (data.ok) f.reset();
        } else {
          if (msgEl) {
            msgEl.textContent = 'Sunucu yanıtı işlenemedi (HTTP ' + res.status + ').';
            msgEl.className = 'follow-msg err';
          }
        }
      } catch (err) {
        if (msgEl) {
          msgEl.textContent = 'Bağlantı hatası. Lütfen tekrar deneyin.';
          msgEl.className = 'follow-msg err';
        }
      } finally {
        if (btn) {
          btn.disabled = false;
          if (btn.tagName === 'INPUT') btn.value = origTxt;
          else btn.textContent = origTxt;
        }
      }
    });
  });

  // Inline Subscriber Commenter Profile & Avatar Editor (triggered by pencil icon next to subscriber name)
  const ghostList = document.getElementById('shbGhostComments');
  if (ghostList) {
    const endpoint = ghostList.getAttribute('data-endpoint') || window.location.pathname;
    let csrfToken = ghostList.getAttribute('data-csrf') || '';
    let modalEl = null;

    const escHtml = (s) => String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

    const initialsOf = (name) => {
      const parts = String(name || 'A').trim().split(/\s+/).filter(Boolean);
      return parts.length >= 2 ? (parts[0][0] + parts[1][0]).toUpperCase() : (parts[0] ? parts[0][0].toUpperCase() : 'A');
    };

    const ensureModal = () => {
      if (modalEl) return modalEl;
      modalEl = document.createElement('div');
      modalEl.className = 'shb-sp-overlay';
      modalEl.hidden = true;
      modalEl.innerHTML = '<div class="shb-sp-dialog" role="dialog" aria-modal="true"><div class="shb-sp-head"><h4 id="shbSpTitle">Yorumcu Profili</h4><button type="button" class="shb-sp-close" id="shbSpClose" aria-label="Kapat">×</button></div><div class="shb-sp-body" id="shbSpBody"></div><div class="shb-sp-foot" id="shbSpFoot"></div></div>';
      document.body.appendChild(modalEl);
      modalEl.addEventListener('click', (e) => { if (e.target === modalEl) closeSpModal(); });
      modalEl.querySelector('#shbSpClose').addEventListener('click', closeSpModal);
      document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && modalEl && !modalEl.hidden) closeSpModal(); });
      return modalEl;
    };

    const closeSpModal = () => { if (modalEl) modalEl.hidden = true; };

    const postAjax = async (fd) => {
      const res = await fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        body: fd
      });
      const txt = await res.text();
      try { return JSON.parse(txt); } catch (_) { return { ok: false, message: 'Sunucu yanıtı işlenemedi.' }; }
    };

    const renderEditForm = (prof, fallbackName) => {
      const m = ensureModal();
      const titleEl = m.querySelector('#shbSpTitle');
      const bodyEl = m.querySelector('#shbSpBody');
      const footEl = m.querySelector('#shbSpFoot');
      titleEl.textContent = 'Yorumcu Profilini Düzenle';
      const curName = prof.display_name || fallbackName || '';
      let curAvatar = prof.avatar || '';
      let removeAvatar = false;
      let selectedFile = null;

      bodyEl.innerHTML = `
        <div class="shb-sp-avrow">
          <div class="shb-sp-av" id="shbSpAvPrev">${curAvatar ? `<img src="${escHtml(curAvatar)}" alt="">` : escHtml(initialsOf(curName))}</div>
          <div class="shb-sp-avbtns">
            <label class="shb-sp-btn" for="shbSpAvFile">Fotoğraf Yükle</label>
            <input type="file" id="shbSpAvFile" accept="image/*" style="display:none;">
            <button type="button" class="shb-sp-btn" id="shbSpAvClear">Kaldır</button>
          </div>
        </div>
        <div class="shb-sp-field"><label for="shbSpName">Görünen Ad</label><input type="text" id="shbSpName" value="${escHtml(curName)}" maxlength="80" placeholder="Adınız Soyadınız"></div>
        <div class="shb-sp-field"><label for="shbSpBio">Kısa Biyografi</label><textarea id="shbSpBio" rows="2" maxlength="240" placeholder="İsteğe bağlı kısa açıklama...">${escHtml(prof.bio || '')}</textarea></div>
        <div class="shb-sp-field" style="margin-bottom:0;"><label for="shbSpWeb">Web Sitesi</label><input type="url" id="shbSpWeb" value="${escHtml(prof.website || '')}" maxlength="255" placeholder="https://..."></div>
        <div class="shb-sp-msg" id="shbSpMsg"></div>
      `;
      footEl.innerHTML = '<button type="button" class="shb-sp-btn" id="shbSpCancel">İptal</button><button type="button" class="shb-sp-btn primary" id="shbSpSave">Kaydet</button>';

      const avPrev = bodyEl.querySelector('#shbSpAvPrev');
      const nameIn = bodyEl.querySelector('#shbSpName');
      const fileIn = bodyEl.querySelector('#shbSpAvFile');
      const msgEl = bodyEl.querySelector('#shbSpMsg');

      const paintPrev = (src) => {
        avPrev.innerHTML = src ? `<img src="${escHtml(src)}" alt="">` : escHtml(initialsOf(nameIn.value || curName));
      };
      nameIn.addEventListener('input', () => { if (!curAvatar && !selectedFile) paintPrev(''); });
      fileIn.addEventListener('change', () => {
        const f = fileIn.files && fileIn.files[0];
        if (!f) return;
        selectedFile = f;
        removeAvatar = false;
        const r = new FileReader();
        r.onload = () => paintPrev(r.result);
        r.readAsDataURL(f);
      });
      bodyEl.querySelector('#shbSpAvClear').addEventListener('click', () => {
        selectedFile = null;
        curAvatar = '';
        removeAvatar = true;
        fileIn.value = '';
        paintPrev('');
      });
      footEl.querySelector('#shbSpCancel').addEventListener('click', closeSpModal);
      const saveBtn = footEl.querySelector('#shbSpSave');
      saveBtn.addEventListener('click', async () => {
        saveBtn.disabled = true;
        saveBtn.textContent = 'Kaydediliyor...';
        msgEl.textContent = '';
        msgEl.className = 'shb-sp-msg';
        const fd = new FormData();
        fd.append('action', 'subscriber_profile_ajax_save');
        fd.append('csrf', csrfToken);
        fd.append('subscriber_id', String(prof.id));
        fd.append('display_name', nameIn.value.trim());
        fd.append('bio', bodyEl.querySelector('#shbSpBio').value.trim());
        fd.append('website', bodyEl.querySelector('#shbSpWeb').value.trim());
        fd.append('avatar_url', curAvatar);
        if (removeAvatar) fd.append('remove_avatar', '1');
        if (selectedFile) fd.append('avatar_file', selectedFile);
        const res = await postAjax(fd);
        if (res && res.ok) {
          msgEl.textContent = res.message || 'Profil güncellendi!';
          msgEl.className = 'shb-sp-msg ok';
          setTimeout(() => window.location.reload(), 450);
        } else {
          msgEl.textContent = (res && res.message) || 'Kaydedilemedi.';
          msgEl.className = 'shb-sp-msg err';
          saveBtn.disabled = false;
          saveBtn.textContent = 'Kaydet';
        }
      });
    };

    const renderVerifyForm = (subId, fallbackName) => {
      const m = ensureModal();
      m.querySelector('#shbSpTitle').textContent = 'Abone Doğrulama';
      const bodyEl = m.querySelector('#shbSpBody');
      const footEl = m.querySelector('#shbSpFoot');
      bodyEl.innerHTML = `
        <p style="margin:0 0 12px;font-size:13.5px;color:#4b5563;">Bu yorumcunun profilini ve avatarını düzenlemek için abone olduğunuz e-posta adresini doğrulayın.</p>
        <div class="shb-sp-field" style="margin-bottom:0;"><label for="shbSpVerifyEmail">Abone E-posta Adresiniz</label><input type="email" id="shbSpVerifyEmail" placeholder="ornek@eposta.com" required></div>
        <div class="shb-sp-msg" id="shbSpMsg"></div>
      `;
      footEl.innerHTML = '<button type="button" class="shb-sp-btn" id="shbSpCancel">İptal</button><button type="button" class="shb-sp-btn primary" id="shbSpVerifyBtn">Devam Et</button>';
      footEl.querySelector('#shbSpCancel').addEventListener('click', closeSpModal);
      const emailIn = bodyEl.querySelector('#shbSpVerifyEmail');
      const vBtn = footEl.querySelector('#shbSpVerifyBtn');
      const msgEl = bodyEl.querySelector('#shbSpMsg');
      setTimeout(() => emailIn.focus(), 60);
      const doVerify = async () => {
        vBtn.disabled = true;
        vBtn.textContent = 'Kontrol ediliyor...';
        msgEl.textContent = '';
        const fd = new FormData();
        fd.append('action', 'subscriber_profile_ajax_verify');
        fd.append('csrf', csrfToken);
        fd.append('subscriber_id', String(subId));
        fd.append('email', emailIn.value.trim());
        const res = await postAjax(fd);
        if (res && res.ok && res.profile) {
          if (res.csrf) csrfToken = res.csrf;
          renderEditForm(res.profile, fallbackName);
        } else {
          msgEl.textContent = (res && res.message) || 'Doğrulanamadı.';
          msgEl.className = 'shb-sp-msg err';
          vBtn.disabled = false;
          vBtn.textContent = 'Devam Et';
        }
      };
      vBtn.addEventListener('click', doVerify);
      emailIn.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); doVerify(); } });
    };

    ghostList.addEventListener('click', async (e) => {
      const toggleBtn = e.target.closest('[data-toggle-thread]');
      if (toggleBtn) {
        e.preventDefault();
        const item = toggleBtn.closest('.shb-gh-item');
        if (item) {
          const collapsed = item.classList.toggle('is-collapsed');
          const expBtn = item.querySelector(':scope > .shb-gh-content > .shb-gh-expand-btn');
          if (expBtn) expBtn.hidden = !collapsed;
        }
        return;
      }
      const delBtn = e.target.closest('.shb-gh-del-btn');
      if (delBtn) {
        e.preventDefault();
        const cid = delBtn.getAttribute('data-del-comment') || '';
        if (!cid || !confirm('Bu yorumu silmek istediğinize emin misiniz?')) return;
        delBtn.disabled = true;
        const fd = new FormData();
        fd.append('action', 'delete_my_comment');
        fd.append('csrf', csrfToken);
        fd.append('comment_id', cid);
        const res = await postAjax(fd);
        if (res && res.ok) {
          const item = delBtn.closest('.shb-gh-item');
          if (item) item.remove();
          const titleEl = document.querySelector('#comments .comments-title, #comments .title');
          if (titleEl && typeof res.remaining === 'number') {
            titleEl.textContent = res.remaining + ' Yorum';
          }
          if (!ghostList.querySelector('.shb-gh-item')) {
            ghostList.innerHTML = '<p class="shb-gh-empty">Henüz yorum yapılmamış. İlk yorumu siz yazın.</p>';
          }
        } else {
          alert((res && res.message) || 'Yorum silinemedi.');
          delBtn.disabled = false;
        }
        return;
      }
      const blkBtn = e.target.closest('.shb-gh-block-btn');
      if (blkBtn) {
        e.preventDefault();
        const cid = blkBtn.getAttribute('data-block-comment') || '';
        const bName = blkBtn.getAttribute('data-block-name') || 'bu yorumcuyu';
        if (!cid) return;
        const reason = prompt(`"${bName}" yorumcusunu engellemek istediğinize emin misiniz?\n\nİsteğe bağlı engelleme sebebi (boş bırakılabilir):`, '');
        if (reason === null) return;
        blkBtn.disabled = true;
        const fd = new FormData();
        fd.append('action', 'block_commenter_inline');
        fd.append('csrf', csrfToken);
        fd.append('comment_id', cid);
        fd.append('reason', reason.trim());
        fd.append('existing_action', 'spam');
        const res = await postAjax(fd);
        if (res && res.ok) {
          const item = blkBtn.closest('.shb-gh-item');
          if (item) item.remove();
          const titleEl = document.querySelector('#comments .comments-title, #comments .title');
          if (titleEl && typeof res.remaining === 'number') {
            titleEl.textContent = res.remaining + ' Yorum';
          }
          if (!ghostList.querySelector('.shb-gh-item')) {
            ghostList.innerHTML = '<p class="shb-gh-empty">Henüz yorum yapılmamış. İlk yorumu siz yazın.</p>';
          }
        } else {
          alert((res && res.message) || 'Yorumcu engellenemedi.');
          blkBtn.disabled = false;
        }
        return;
      }
      const btn = e.target.closest('.shb-gh-edit-btn');
      if (!btn) return;
      e.preventDefault();
      const subId = btn.getAttribute('data-sub-edit') || '';
      const subName = btn.getAttribute('data-sub-name') || '';
      if (!subId) return;
      const m = ensureModal();
      m.querySelector('#shbSpTitle').textContent = 'Yorumcu Profili';
      m.querySelector('#shbSpBody').innerHTML = '<p style="margin:8px 0;font-size:13.5px;color:#6b7280;">Yükleniyor...</p>';
      m.querySelector('#shbSpFoot').innerHTML = '';
      m.hidden = false;
      const fd = new FormData();
      fd.append('action', 'subscriber_profile_ajax_get');
      fd.append('subscriber_id', subId);
      const res = await postAjax(fd);
      if (res && res.csrf) csrfToken = res.csrf;
      if (res && res.ok) {
        if (res.needs_verify) renderVerifyForm(subId, subName);
        else if (res.profile) renderEditForm(res.profile, subName);
      } else {
        m.querySelector('#shbSpBody').innerHTML = `<p class="shb-sp-msg err">${escHtml((res && res.message) || 'Profil bilgisi yüklenemedi.')}</p>`;
        m.querySelector('#shbSpFoot').innerHTML = '<button type="button" class="shb-sp-btn" id="shbSpErrClose">Kapat</button>';
        m.querySelector('#shbSpErrClose').addEventListener('click', closeSpModal);
      }
    });
  }

  // ==================== LOOPING MEDIA PLAYLIST WIDGET ====================
  const playlistEls = Array.from(document.querySelectorAll('.playlist-widget[data-playlist-config]'));
  if (playlistEls.length > 0) {
    let ytApiPromise = null;
    const ensureYouTubeApi = () => {
      if (window.YT && window.YT.Player) return Promise.resolve(window.YT);
      if (ytApiPromise) return ytApiPromise;
      ytApiPromise = new Promise((resolve) => {
        const prevReady = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => {
          if (typeof prevReady === 'function') {
            try { prevReady(); } catch (_) {}
          }
          resolve(window.YT);
        };
        if (!document.querySelector('script[src*="youtube.com/iframe_api"]')) {
          const s = document.createElement('script');
          s.src = 'https://www.youtube.com/iframe_api';
          s.async = true;
          document.head.appendChild(s);
        }
        // Fallback timeout if YouTube script is blocked by client
        setTimeout(() => {
          if (window.YT && window.YT.Player) resolve(window.YT);
          else resolve(null);
        }, 6000);
      });
      return ytApiPromise;
    };

    const iframeListeners = new Map();
    window.addEventListener('message', (ev) => {
      let data = ev.data;
      if (typeof data === 'string') {
        try { data = JSON.parse(data); } catch (_) { return; }
      }
      if (!data || typeof data !== 'object') return;
      iframeListeners.forEach((handler, win) => {
        if (ev.source === win) {
          try { handler(data, ev.origin); } catch (_) {}
        }
      });
    });

    let plUidCounter = 0;
    const isAdminOrPreview = (() => {
      try {
        if (window.self !== window.top) return true;
      } catch (_) {
        return true;
      }
      if (document.body && document.body.dataset && document.body.dataset.preview === '1') return true;
      if (document.querySelector('meta[name="shb-preview"]')) return true;
      if (/\/(admin|preview)(\/|$)/i.test(window.location.pathname || '')) return true;
      return false;
    })();

    const isWidgetVisible = (el) => {
      if (!el || !el.isConnected) return false;
      const st = window.getComputedStyle(el);
      if (st.display === 'none' || st.visibility === 'hidden' || parseFloat(st.opacity || '1') <= 0) return false;
      const rect = el.getBoundingClientRect();
      return rect.width > 16 && rect.height > 16;
    };

    const isWidgetInViewport = (el) => {
      if (!isWidgetVisible(el)) return false;
      const r = el.getBoundingClientRect();
      const vh = window.innerHeight || document.documentElement.clientHeight || 0;
      const vw = window.innerWidth || document.documentElement.clientWidth || 0;
      return r.bottom > 0 && r.top < vh && r.right > 0 && r.left < vw;
    };

    let autoPlayClaimed = false;

    playlistEls.forEach((root) => {
      let cfg = null;
      try { cfg = JSON.parse(root.getAttribute('data-playlist-config') || '{}'); } catch (_) { cfg = null; }
      if (!cfg || !Array.isArray(cfg.items) || !cfg.items.length) return;

      const items = cfg.items;
      const stage = root.querySelector('[data-pl-stage]');
      const titleEl = root.querySelector('[data-pl-title]');
      const artistEl = root.querySelector('[data-pl-artist]');
      const platEl = root.querySelector('[data-pl-platform]');
      const counterEl = root.querySelector('[data-pl-counter]');
      const extEl = root.querySelector('[data-pl-ext]');
      const prevBtn = root.querySelector('[data-pl-prev]');
      const nextBtn = root.querySelector('[data-pl-next]');
      const loopBtn = root.querySelector('[data-pl-loop]');
      const loopLbl = root.querySelector('[data-pl-loop-lbl]');
      const shufBtn = root.querySelector('[data-pl-shuffle]');
      const listEl = root.querySelector('[data-pl-list]');

      let loopMode = ['all', 'one', 'none'].includes(cfg.loop_mode) ? cfg.loop_mode : 'all';
      let shuffleOn = !!cfg.shuffle;
      const autoplayNext = cfg.autoplay_next !== false;
      const autoplayOnLoad = (cfg.autoplay_on_load !== false) && !isAdminOrPreview;
      let userInteracted = false;
      let order = items.map((_, i) => i);
      let pos = 0;
      let activeYtPlayer = null;
      let activeFrameWin = null;
      let activeHtmlMedia = null;
      let trackToken = 0;
      let pendingGestureCleanup = null;

      const clearPendingGesture = () => {
        if (typeof pendingGestureCleanup === 'function') {
          pendingGestureCleanup();
          pendingGestureCleanup = null;
        }
      };

      const bindOneTimeGesture = (fn) => {
        clearPendingGesture();
        const evs = ['pointerdown', 'click', 'touchstart', 'keydown'];
        const handler = () => {
          clearPendingGesture();
          try { fn(); } catch (_) {}
        };
        evs.forEach((ev) => window.addEventListener(ev, handler, { capture: true, passive: true }));
        pendingGestureCleanup = () => {
          evs.forEach((ev) => window.removeEventListener(ev, handler, { capture: true }));
        };
      };

      const showUnmuteBadge = (onUnmute) => {
        if (!stage) return;
        const old = stage.querySelector('.pl-unmute-btn');
        if (old) old.remove();
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'pl-unmute-btn';
        btn.innerHTML = '<svg viewBox="0 -960 960 960" width="14" height="14"><path fill="currentColor" d="M560-131v-82q90-26 145-100t55-168q0-94-55-168T560-749v-82q124 28 202 125.5T840-481q0 127-78 224.5T560-131ZM120-360v-240h160l200-200v640L280-360H120Zm440 40v-322q47 22 73.5 66t26.5 96q0 51-26.5 94.5T560-320Z"/></svg><span>Sesi Aç</span>';
        const doUnmute = () => {
          btn.remove();
          onUnmute();
        };
        btn.addEventListener('click', (e) => { e.stopPropagation(); doUnmute(); });
        stage.appendChild(btn);
        bindOneTimeGesture(doUnmute);
      };

      const rebuildOrder = (keepTrackIdx) => {
        order = items.map((_, i) => i);
        if (shuffleOn && order.length > 1) {
          for (let i = order.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [order[i], order[j]] = [order[j], order[i]];
          }
        }
        if (typeof keepTrackIdx === 'number') {
          const found = order.indexOf(keepTrackIdx);
          pos = found >= 0 ? found : 0;
        } else {
          pos = 0;
        }
      };

      const cleanupActive = () => {
        clearPendingGesture();
        if (activeYtPlayer) {
          try { activeYtPlayer.destroy(); } catch (_) {}
          activeYtPlayer = null;
        }
        if (activeFrameWin) {
          iframeListeners.delete(activeFrameWin);
          activeFrameWin = null;
        }
        if (activeHtmlMedia) {
          try { activeHtmlMedia.pause(); activeHtmlMedia.removeAttribute('src'); activeHtmlMedia.load(); } catch (_) {}
          activeHtmlMedia = null;
        }
      };

      const updateLoopUi = () => {
        if (!loopBtn) return;
        loopBtn.classList.toggle('is-active', loopMode !== 'none');
        loopBtn.classList.toggle('is-loop-one', loopMode === 'one');
        const txt = loopMode === 'one' ? 'Tek Döngü' : (loopMode === 'all' ? 'Döngü' : 'Döngü Kapalı');
        if (loopLbl) loopLbl.textContent = txt;
        loopBtn.title = loopMode === 'one'
          ? 'Tek parça döngüde (değiştirmek için tıklayın)'
          : (loopMode === 'all' ? 'Tüm liste döngüde (değiştirmek için tıklayın)' : 'Döngü kapalı (açmak için tıklayın)');
        if (activeHtmlMedia) {
          activeHtmlMedia.loop = (loopMode === 'one') || (loopMode === 'all' && items.length === 1);
        }
      };

      const updateShuffleUi = () => {
        if (!shufBtn) return;
        shufBtn.classList.toggle('is-active', shuffleOn);
        shufBtn.title = shuffleOn ? 'Karışık çalma açık' : 'Karışık çal';
      };

      const handleTrackEnded = (tokenAtStart) => {
        if (tokenAtStart !== trackToken) return;
        if (loopMode === 'one') {
          if (activeYtPlayer && typeof activeYtPlayer.seekTo === 'function') {
            try { activeYtPlayer.seekTo(0, true); activeYtPlayer.playVideo(); return; } catch (_) {}
          }
          if (activeHtmlMedia) {
            try { activeHtmlMedia.currentTime = 0; activeHtmlMedia.play().catch(() => {}); return; } catch (_) {}
          }
          loadPosition(pos, true);
          return;
        }
        if (!autoplayNext) return;
        if (pos + 1 < order.length) {
          loadPosition(pos + 1, true);
        } else if (loopMode === 'all') {
          if (shuffleOn && order.length > 1) rebuildOrder();
          loadPosition(0, true);
        }
      };

      const highlightList = (trackIdx) => {
        if (!listEl) return;
        listEl.querySelectorAll('.pl-item').forEach((li) => {
          const isCur = parseInt(li.getAttribute('data-pl-idx') || '-1', 10) === trackIdx;
          li.classList.toggle('is-active', isCur);
          if (isCur && listEl.scrollHeight > listEl.clientHeight) {
            const top = li.offsetTop - listEl.offsetTop;
            const bot = top + li.offsetHeight;
            if (top < listEl.scrollTop || bot > listEl.scrollTop + listEl.clientHeight) {
              listEl.scrollTo({ top: Math.max(0, top - 24), behavior: 'smooth' });
            }
          }
        });
      };

      const loadPosition = (newPos, autoPlay) => {
        if (!order.length) return;
        pos = ((newPos % order.length) + order.length) % order.length;
        const trackIdx = order[pos];
        const it = items[trackIdx];
        if (!it || !stage) return;

        trackToken++;
        const myToken = trackToken;
        cleanupActive();

        // Update Now Playing UI
        if (titleEl) titleEl.textContent = it.title || 'Parça';
        if (artistEl) {
          artistEl.textContent = it.artist || '';
          artistEl.hidden = !it.artist;
        }
        if (platEl) {
          platEl.textContent = it.platform_label || 'Medya';
          platEl.className = 'pl-badge plat-' + (it.platform || 'audio');
        }
        if (counterEl) counterEl.textContent = (trackIdx + 1) + ' / ' + items.length;
        if (extEl) extEl.href = it.url || '#';
        highlightList(trackIdx);

        stage.className = 'pl-stage is-' + (it.platform || 'audio') + (it.kind === 'video' ? ' is-video' : ' is-audio');
        stage.innerHTML = '';

        // 1. YouTube single video or playlist
        if (it.platform === 'youtube' || it.platform === 'youtube_list') {
          const holderId = 'shbYtPl_' + (++plUidCounter);
          const holder = document.createElement('div');
          holder.id = holderId;
          holder.className = 'pl-yt-holder';
          stage.appendChild(holder);

          const renderYtIframeFallback = () => {
            if (myToken !== trackToken) return;
            const singleLoop = (loopMode === 'one' || (loopMode === 'all' && items.length === 1)) && it.platform === 'youtube';
            let src = it.embed_url;
            if (autoPlay) src += (src.includes('?') ? '&' : '?') + 'autoplay=1';
            if (singleLoop && it.media_id) src += '&loop=1&playlist=' + encodeURIComponent(it.media_id);
            const ifr = document.createElement('iframe');
            ifr.src = src;
            ifr.setAttribute('allowfullscreen', '');
            ifr.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
            ifr.setAttribute('allow', 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share');
            stage.innerHTML = '';
            stage.appendChild(ifr);
          };

          ensureYouTubeApi().then((YT) => {
            if (myToken !== trackToken) return;
            if (!YT || !YT.Player || !document.getElementById(holderId)) {
              renderYtIframeFallback();
              return;
            }
            const playerVars = {
              rel: 0,
              playsinline: 1,
              autoplay: autoPlay ? 1 : 0,
              modestbranding: 1,
              origin: window.location.origin
            };
            const opts = {
              width: '100%',
              height: '100%',
              playerVars,
              events: {
                onReady: (ev) => {
                  if (myToken !== trackToken || !autoPlay) return;
                  try { ev.target.playVideo(); } catch (_) {}
                  // If browser blocks unmuted autoplay on initial load, start muted immediately & unmute on first gesture
                  setTimeout(() => {
                    if (myToken !== trackToken || !activeYtPlayer) return;
                    try {
                      const st = activeYtPlayer.getPlayerState ? activeYtPlayer.getPlayerState() : -1;
                      if (st !== 1 && st !== 3) {
                        activeYtPlayer.mute();
                        activeYtPlayer.playVideo();
                        showUnmuteBadge(() => {
                          try {
                            if (activeYtPlayer) {
                              activeYtPlayer.unMute();
                              activeYtPlayer.setVolume(100);
                              activeYtPlayer.playVideo();
                            }
                          } catch (_) {}
                        });
                      }
                    } catch (_) {}
                  }, 650);
                },
                onStateChange: (ev) => {
                  if (myToken !== trackToken) return;
                  root.classList.toggle('is-playing', ev.data === 1);
                  if (ev.data === 0) {
                    handleTrackEnded(myToken);
                  }
                },
                onError: () => {
                  if (myToken !== trackToken) return;
                  if (items.length > 1 && autoplayNext) {
                    setTimeout(() => handleTrackEnded(myToken), 1500);
                  }
                }
              }
            };
            if (it.platform === 'youtube_list') {
              playerVars.listType = 'playlist';
              playerVars.list = it.list_id || it.media_id;
              if (loopMode !== 'none') playerVars.loop = 1;
            } else {
              opts.videoId = it.media_id;
            }
            try {
              activeYtPlayer = new YT.Player(holderId, opts);
            } catch (_) {
              renderYtIframeFallback();
            }
          });
          return;
        }

        // 2. Spotify Embed
        if (it.platform === 'spotify') {
          const ifr = document.createElement('iframe');
          const spDark = root.classList.contains('is-dark') || document.body.classList.contains('theme-awesome-dark');
          ifr.src = it.embed_url + (spDark ? '&theme=0' : '');
          ifr.className = 'pl-spotify-frame';
          ifr.setAttribute('allow', 'autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture');
          ifr.setAttribute('loading', 'lazy');
          stage.appendChild(ifr);

          let spStarted = false;
          let spEndedFired = false;
          ifr.addEventListener('load', () => {
            if (myToken !== trackToken || !ifr.contentWindow) return;
            activeFrameWin = ifr.contentWindow;
            iframeListeners.set(activeFrameWin, (msg, origin) => {
              if (myToken !== trackToken) return;
              if (origin && !/spotify\.com/i.test(origin)) return;
              if (msg.type === 'playback_update' && msg.payload) {
                const p = msg.payload;
                const dur = Number(p.duration || 0);
                const cur = Number(p.position || 0);
                if (!p.isPaused) {
                  spStarted = true;
                  root.classList.add('is-playing');
                } else {
                  root.classList.remove('is-playing');
                }
                if (spStarted && !spEndedFired && dur > 0 && cur >= dur - 600 && p.isPaused) {
                  spEndedFired = true;
                  setTimeout(() => handleTrackEnded(myToken), 350);
                }
              }
            });
          });
          return;
        }

        // 3. SoundCloud Embed
        if (it.platform === 'soundcloud') {
          const ifr = document.createElement('iframe');
          let scUrl = it.embed_url;
          if (autoPlay) scUrl = scUrl.replace('auto_play=false', 'auto_play=true');
          ifr.src = scUrl;
          ifr.className = 'pl-sc-frame';
          ifr.setAttribute('allow', 'autoplay');
          ifr.setAttribute('loading', 'lazy');
          stage.appendChild(ifr);
          ifr.addEventListener('load', () => {
            if (myToken !== trackToken || !ifr.contentWindow) return;
            activeFrameWin = ifr.contentWindow;
            const sendSc = (payload) => {
              try { ifr.contentWindow.postMessage(JSON.stringify(payload), 'https://w.soundcloud.com'); } catch (_) {}
            };
            sendSc({ method: 'addEventListener', value: 'finish' });
            sendSc({ method: 'addEventListener', value: 'play' });
            sendSc({ method: 'addEventListener', value: 'pause' });
            iframeListeners.set(activeFrameWin, (msg, origin) => {
              if (myToken !== trackToken) return;
              if (origin && !/soundcloud\.com/i.test(origin)) return;
              if (msg.method === 'ready') {
                sendSc({ method: 'addEventListener', value: 'finish' });
                sendSc({ method: 'addEventListener', value: 'play' });
                sendSc({ method: 'addEventListener', value: 'pause' });
              } else if (msg.method === 'play') {
                root.classList.add('is-playing');
              } else if (msg.method === 'pause') {
                root.classList.remove('is-playing');
              } else if (msg.method === 'finish') {
                root.classList.remove('is-playing');
                handleTrackEnded(myToken);
              }
            });
          });
          return;
        }

        // 4. Vimeo Embed
        if (it.platform === 'vimeo') {
          const ifr = document.createElement('iframe');
          let vmUrl = it.embed_url;
          if (autoPlay) vmUrl += (vmUrl.includes('?') ? '&' : '?') + 'autoplay=1';
          ifr.src = vmUrl;
          ifr.setAttribute('allow', 'autoplay; fullscreen; picture-in-picture');
          ifr.setAttribute('allowfullscreen', '');
          stage.appendChild(ifr);
          ifr.addEventListener('load', () => {
            if (myToken !== trackToken || !ifr.contentWindow) return;
            activeFrameWin = ifr.contentWindow;
            const sendVm = (payload) => {
              try { ifr.contentWindow.postMessage(JSON.stringify(payload), '*'); } catch (_) {}
            };
            iframeListeners.set(activeFrameWin, (msg, origin) => {
              if (myToken !== trackToken) return;
              if (origin && !/vimeo\.com/i.test(origin)) return;
              if (msg.event === 'ready') {
                sendVm({ method: 'addEventListener', value: 'finish' });
                sendVm({ method: 'addEventListener', value: 'play' });
                sendVm({ method: 'addEventListener', value: 'pause' });
                if (autoPlay) sendVm({ method: 'play' });
              } else if (msg.event === 'play') {
                root.classList.add('is-playing');
              } else if (msg.event === 'pause') {
                root.classList.remove('is-playing');
              } else if (msg.event === 'finish') {
                root.classList.remove('is-playing');
                handleTrackEnded(myToken);
              }
            });
          });
          return;
        }

        // 5. Direct HTML5 Video
        if (it.platform === 'video') {
          const vid = document.createElement('video');
          vid.controls = true;
          vid.playsInline = true;
          vid.preload = 'metadata';
          vid.src = it.embed_url || it.url;
          vid.loop = (loopMode === 'one') || (loopMode === 'all' && items.length === 1);
          vid.className = 'pl-native-video';
          stage.appendChild(vid);
          activeHtmlMedia = vid;
          vid.addEventListener('play', () => root.classList.add('is-playing'));
          vid.addEventListener('pause', () => root.classList.remove('is-playing'));
          vid.addEventListener('ended', () => {
            root.classList.remove('is-playing');
            handleTrackEnded(myToken);
          });
          if (autoPlay) {
            vid.play().catch(() => {
              if (myToken !== trackToken) return;
              vid.muted = true;
              vid.play().then(() => {
                showUnmuteBadge(() => { vid.muted = false; vid.play().catch(() => {}); });
              }).catch(() => {
                bindOneTimeGesture(() => { vid.muted = false; vid.play().catch(() => {}); });
              });
            });
          }
          return;
        }

        // 6. Direct HTML5 Audio (MP3 / OGG / WAV / FLAC / M4A)
        const audioWrap = document.createElement('div');
        audioWrap.className = 'pl-native-audio-wrap';
        const aud = document.createElement('audio');
        aud.controls = true;
        aud.preload = 'metadata';
        aud.src = it.embed_url || it.url;
        aud.loop = (loopMode === 'one') || (loopMode === 'all' && items.length === 1);
        aud.className = 'pl-native-audio';
        audioWrap.appendChild(aud);
        stage.appendChild(audioWrap);
        activeHtmlMedia = aud;
        aud.addEventListener('play', () => root.classList.add('is-playing'));
        aud.addEventListener('pause', () => root.classList.remove('is-playing'));
        aud.addEventListener('ended', () => {
          root.classList.remove('is-playing');
          handleTrackEnded(myToken);
        });
        if (autoPlay) {
          aud.play().catch(() => {
            if (myToken !== trackToken) return;
            bindOneTimeGesture(() => { aud.play().catch(() => {}); });
          });
        }
      };

      if (prevBtn) prevBtn.addEventListener('click', () => { userInteracted = true; loadPosition(pos - 1, true); });
      if (nextBtn) nextBtn.addEventListener('click', () => { userInteracted = true; loadPosition(pos + 1, true); });
      if (loopBtn) {
        loopBtn.addEventListener('click', () => {
          loopMode = loopMode === 'all' ? 'one' : (loopMode === 'one' ? 'none' : 'all');
          updateLoopUi();
        });
      }
      if (shufBtn) {
        shufBtn.addEventListener('click', () => {
          const curTrack = order[pos] || 0;
          shuffleOn = !shuffleOn;
          rebuildOrder(curTrack);
          updateShuffleUi();
        });
      }
      if (listEl) {
        listEl.addEventListener('click', (e) => {
          const btn = e.target.closest('[data-pl-select]');
          if (!btn) return;
          userInteracted = true;
          const idx = parseInt(btn.getAttribute('data-pl-select') || '0', 10);
          const foundPos = order.indexOf(idx);
          loadPosition(foundPos >= 0 ? foundPos : 0, true);
        });
      }

      rebuildOrder();
      updateLoopUi();
      updateShuffleUi();

      if (autoplayOnLoad && !autoPlayClaimed && isWidgetInViewport(root)) {
        autoPlayClaimed = true;
        loadPosition(0, true);
      } else {
        loadPosition(0, false);
        if (autoplayOnLoad && typeof IntersectionObserver !== 'undefined') {
          const io = new IntersectionObserver((entries) => {
            if (userInteracted || autoPlayClaimed) {
              io.disconnect();
              return;
            }
            const visibleNow = entries.some((en) => en.isIntersecting) && isWidgetVisible(root);
            if (visibleNow) {
              autoPlayClaimed = true;
              io.disconnect();
              loadPosition(pos, true);
            }
          }, { threshold: 0.15 });
          io.observe(root);
        }
      }
    });
  }

  // ==================== PAYMENT WIDGET (TURKEY & GLOBAL CHECKOUT) ====================
  const payWidgets = Array.from(document.querySelectorAll('.payment-widget[data-pay-widget]'));
  if (payWidgets.length > 0) {
    const escPay = (s) => String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

    const formatPayMoney = (amt, currency, sym) => {
      const n = Number(amt);
      if (!isFinite(n) || n <= 0) return '';
      const f = n.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      return currency === 'TRY' ? (f + ' ' + sym) : (sym + f);
    };

    const openPayModal = (title, bodyHtml, isIframeUrl = false) => {
      const ov = document.createElement('div');
      ov.className = 'pay-modal-overlay';
      ov.innerHTML = `<div class="pay-modal-box" role="dialog" aria-modal="true"><div class="pay-modal-head"><span>${escPay(title)}</span><button type="button" class="pay-modal-close" aria-label="Kapat">×</button></div><div class="pay-modal-body"></div></div>`;
      const body = ov.querySelector('.pay-modal-body');
      if (isIframeUrl) {
        const ifr = document.createElement('iframe');
        ifr.src = bodyHtml;
        ifr.setAttribute('allow', 'payment');
        body.appendChild(ifr);
      } else {
        body.innerHTML = bodyHtml;
        // Re-execute scripts returned by iyzico checkoutFormContent
        body.querySelectorAll('script').forEach((oldSc) => {
          const newSc = document.createElement('script');
          if (oldSc.src) newSc.src = oldSc.src;
          else newSc.textContent = oldSc.textContent;
          oldSc.replaceWith(newSc);
        });
      }
      const close = () => ov.remove();
      ov.querySelector('.pay-modal-close').addEventListener('click', close);
      ov.addEventListener('click', (e) => { if (e.target === ov) close(); });
      document.body.appendChild(ov);
    };

    payWidgets.forEach((pw) => {
      const form = pw.querySelector('.pay-form');
      if (!form) return;
      const currency = pw.getAttribute('data-currency') || 'TRY';
      const sym = pw.getAttribute('data-symbol') || '₺';
      const btnBase = pw.getAttribute('data-btn-label') || 'Ödeme Yap';
      const amtInput = form.querySelector('.pay-amount-input');
      const presetBtns = Array.from(form.querySelectorAll('[data-pay-preset]'));
      const gwCards = Array.from(form.querySelectorAll('.pay-gw-card'));
      const submitBtn = form.querySelector('.pay-submit-btn');
      const btnTxtEl = form.querySelector('[data-pay-btn-txt]');
      const resultEl = form.querySelector('.pay-result');

      const syncBtnLabel = () => {
        if (!btnTxtEl || !amtInput) return;
        const m = formatPayMoney(amtInput.value, currency, sym);
        btnTxtEl.textContent = m ? (btnBase + ' · ' + m) : btnBase;
      };

      presetBtns.forEach((pb) => {
        pb.addEventListener('click', () => {
          presetBtns.forEach((x) => x.classList.remove('is-active'));
          pb.classList.add('is-active');
          if (amtInput) {
            amtInput.value = pb.getAttribute('data-pay-preset') || '';
            syncBtnLabel();
          }
        });
      });

      if (amtInput) {
        amtInput.addEventListener('input', () => {
          presetBtns.forEach((x) => x.classList.toggle('is-active', x.getAttribute('data-pay-preset') === amtInput.value));
          syncBtnLabel();
        });
      }

      gwCards.forEach((card) => {
        const rad = card.querySelector('input[type="radio"]');
        if (!rad) return;
        rad.addEventListener('change', () => {
          gwCards.forEach((c) => c.classList.toggle('is-selected', c === card));
        });
      });

      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const endpoint = form.getAttribute('data-endpoint') || form.getAttribute('action') || window.location.href;
        if (resultEl) resultEl.innerHTML = '';
        const origTxt = btnTxtEl ? btnTxtEl.textContent : '';
        if (submitBtn) submitBtn.disabled = true;
        if (btnTxtEl) btnTxtEl.textContent = 'Ödeme hazırlanıyor...';

        try {
          const res = await fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: new FormData(form)
          });
          const raw = await res.text();
          let data = null;
          try { data = JSON.parse(raw); } catch (_) { data = null; }
          if (!data || !data.ok) {
            if (resultEl) {
              resultEl.innerHTML = `<div class="pay-err">${escPay((data && data.message) || 'Ödeme başlatılamadı.')}</div>`;
            }
            return;
          }

          if (data.mode === 'redirect' && data.redirect_url) {
            window.location.href = data.redirect_url;
            return;
          }
          if (data.mode === 'html_form' && data.form_action && data.form_fields) {
            const dynForm = document.createElement('form');
            dynForm.method = 'POST';
            dynForm.action = data.form_action;
            Object.entries(data.form_fields).forEach(([k, v]) => {
              const inp = document.createElement('input');
              inp.type = 'hidden';
              inp.name = k;
              inp.value = String(v == null ? '' : v);
              dynForm.appendChild(inp);
            });
            document.body.appendChild(dynForm);
            dynForm.submit();
            return;
          }
          if (data.mode === 'iframe' && data.iframe_url) {
            openPayModal('Güvenli Ödeme · ' + (data.order_code || ''), data.iframe_url, true);
            return;
          }
          if (data.mode === 'checkout_html' && data.checkout_html) {
            openPayModal('Güvenli Ödeme · ' + (data.order_code || ''), '<div id="iyzipay-checkout-form" class="responsive"></div>' + data.checkout_html, false);
            return;
          }
          if (data.mode === 'bank_transfer' && data.bank && resultEl) {
            const b = data.bank;
            resultEl.innerHTML = `
              <div class="pay-bank-box">
                <div style="font-weight:700;color:#137333;">Havale / EFT / FAST Bilgileri</div>
                <div class="pay-bank-row"><span>Sipariş Kodu:</span><span><strong>${escPay(data.order_code)}</strong> <button type="button" class="pay-copy-mini" data-pay-copy="${escPay(data.order_code)}">Kopyala</button></span></div>
                <div class="pay-bank-row"><span>Tutar:</span><strong>${escPay(data.amount_formatted || '')}</strong></div>
                ${b.bank_name ? `<div class="pay-bank-row"><span>Banka:</span><span>${escPay(b.bank_name)}</span></div>` : ''}
                ${b.account_holder ? `<div class="pay-bank-row"><span>Alıcı:</span><span>${escPay(b.account_holder)}</span></div>` : ''}
                ${b.iban ? `<div class="pay-bank-row"><span>IBAN:</span><span><code>${escPay(b.iban)}</code> <button type="button" class="pay-copy-mini" data-pay-copy="${escPay(b.iban)}">Kopyala</button></span></div>` : ''}
                ${b.swift_code ? `<div class="pay-bank-row"><span>SWIFT/BIC:</span><span><code>${escPay(b.swift_code)}</code></span></div>` : ''}
                ${b.instructions ? `<div style="font-size:11.5px;opacity:.85;margin-top:2px;">${escPay(b.instructions)}</div>` : ''}
              </div>
            `;
            resultEl.querySelectorAll('[data-pay-copy]').forEach((cb) => {
              cb.addEventListener('click', async () => {
                const v = cb.getAttribute('data-pay-copy') || '';
                try {
                  await navigator.clipboard.writeText(v);
                  cb.textContent = 'Kopyalandı';
                  setTimeout(() => { cb.textContent = 'Kopyala'; }, 1600);
                } catch (_) {
                  prompt('Kopyalayın:', v);
                }
              });
            });
          }
        } catch (_) {
          if (resultEl) {
            resultEl.innerHTML = '<div class="pay-err">Bağlantı hatası. Lütfen tekrar deneyin.</div>';
          }
        } finally {
          if (submitBtn) submitBtn.disabled = false;
          if (btnTxtEl) btnTxtEl.textContent = origTxt;
        }
      });
    });
  }
})();
