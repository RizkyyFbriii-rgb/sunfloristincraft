const els = [...document.querySelectorAll('.rv, .rvg')];

if (!('IntersectionObserver' in window)) {
  els.forEach(el => el.classList.add('in'));
} else {
  const io = new IntersectionObserver((entries, obs) => {
    entries.forEach(e => {
      // Anything already scrolled past must show, or a deep link leaves it blank.
      if (!e.isIntersecting && e.boundingClientRect.top > 0) return;
      e.target.classList.add('in');
      obs.unobserve(e.target);
    });
  }, { rootMargin: '0px 0px -40px 0px' });
  els.forEach(el => io.observe(el));

  // A jump past a block never reports an intersection for it, so sweep on scroll.
  let queued = false;
  const sweep = () => {
    queued = false;
    const limit = window.innerHeight - 40;
    for (let i = els.length - 1; i >= 0; i--) {
      if (els[i].getBoundingClientRect().top >= limit) continue;
      els[i].classList.add('in');
      io.unobserve(els[i]);
      els.splice(i, 1);
    }
    if (!els.length) window.removeEventListener('scroll', onScroll);
  };
  const onScroll = () => {
    if (queued) return;
    queued = true;
    requestAnimationFrame(sweep);
  };
  window.addEventListener('scroll', onScroll, { passive: true });
}
