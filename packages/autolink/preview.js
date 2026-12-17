
(() => {
  'use strict';
  const selector = 'a.autolink[data-autolink-title]';
  if (!document.querySelector(selector)) return;
  const card = document.createElement('a');
  card.className = 'autolink-preview';
  card.id = 'cms-autolink-preview';
  // The original link is already in the tab order; the card duplicates its destination.
  card.tabIndex = -1;
  card.hidden = true;
  const title = document.createElement('span');
  title.className = 'autolink-preview-title';
  const summary = document.createElement('span');
  summary.className = 'autolink-preview-summary';
  summary.id = 'cms-autolink-preview-summary';
  card.append(title, summary);
  document.body.append(card);
  let active = null, pending = null, showTimer = 0, hideTimer = 0, previousDescription = null;
  function hide() {
    clearTimeout(showTimer);
    clearTimeout(hideTimer);
    pending = null;
    if (active) {
      if (previousDescription === null) active.removeAttribute('aria-describedby');
      else active.setAttribute('aria-describedby', previousDescription);
    }
    active = null;
    previousDescription = null;
    card.hidden = true;
    card.removeAttribute('href');
  }
  function place() {
    if (!active || card.hidden) return;
    const r = active.getBoundingClientRect(), gap = 8, margin = 12;
    const w = card.offsetWidth, h = card.offsetHeight;
    let x = Math.max(margin, Math.min(r.left, window.innerWidth - w - margin));
    let y = r.bottom + gap;
    if (y + h > window.innerHeight - margin && r.top - h - gap >= margin) y = r.top - h - gap;
    y = Math.max(margin, Math.min(y, window.innerHeight - h - margin));
    card.style.left = x + 'px';
    card.style.top = y + 'px';
  }
  function show(link) {
    hide();
    active = link;
    card.setAttribute('href', link.getAttribute('href'));
    title.textContent = link.dataset.autolinkTitle || '';
    summary.textContent = link.dataset.autolinkSummary || '';
    previousDescription = link.getAttribute('aria-describedby');
    link.setAttribute('aria-describedby', [previousDescription, summary.id].filter(Boolean).join(' '));
    card.hidden = false;
    place();
  }
  function schedule(link, delay) {
    clearTimeout(hideTimer);
    if (link === active) {
      clearTimeout(showTimer);
      pending = null;
      return;
    }
    clearTimeout(showTimer);
    pending = link;
    showTimer = setTimeout(() => { if (pending === link) show(link); }, delay);
  }
  function scheduleHide() {
    clearTimeout(showTimer);
    pending = null;
    clearTimeout(hideTimer);
    hideTimer = setTimeout(() => {
      if (!card.matches(':hover') && !card.contains(document.activeElement)) hide();
    }, 320);
  }
  function anchor(node) { return node instanceof Element ? node.closest(selector) : null; }
  document.addEventListener('pointerover', e => {
    if (e.pointerType === 'touch') return;
    const link = anchor(e.target);
    if (link && !link.contains(e.relatedTarget)) schedule(link, 280);
  });
  document.addEventListener('pointerout', e => {
    const link = anchor(e.target);
    if (link && !link.contains(e.relatedTarget) && !card.contains(e.relatedTarget)) scheduleHide();
  });
  card.addEventListener('pointerenter', () => { clearTimeout(hideTimer); clearTimeout(showTimer); pending = null; });
  card.addEventListener('focusin', () => clearTimeout(hideTimer));
  card.addEventListener('focusout', e => { if (!card.contains(e.relatedTarget) && (!active || !active.contains(e.relatedTarget))) scheduleHide(); });
  card.addEventListener('pointerleave', e => { if (!active || !active.contains(e.relatedTarget)) scheduleHide(); });
  document.addEventListener('focusin', e => {
    const link = anchor(e.target);
    if (link && link.matches(':focus-visible')) schedule(link, 0);
  });
  document.addEventListener('focusout', e => { if (anchor(e.target)) scheduleHide(); });
  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    const origin = active;
    const restore = card.contains(document.activeElement);
    hide();
    if (restore && origin) { origin.focus({preventScroll: true}); hide(); }
  });
  document.addEventListener('click', e => { if (anchor(e.target)) hide(); });
  window.addEventListener('scroll', e => { if (e.target !== card) hide(); }, true);
  window.addEventListener('resize', place);
})();
