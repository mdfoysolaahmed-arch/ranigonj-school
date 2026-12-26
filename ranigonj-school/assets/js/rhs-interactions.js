(function(){
  if(window.__rhsMotionLoaded)return;window.__rhsMotionLoaded=true;
  const reduce=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const bar=document.createElement('div');bar.className='rhs-scroll-progress';document.body.appendChild(bar);
  const update=()=>{const max=document.documentElement.scrollHeight-window.innerHeight;bar.style.width=(max>0?(window.scrollY/max)*100:0)+'%'};
  window.addEventListener('scroll',update,{passive:true});update();
  if(!reduce && 'IntersectionObserver' in window){
    const targets=document.querySelectorAll('main section, body>section, .container>.card, .quick-card, .notice-card, .news-card, .teacher-card, .rhs-student-card, .rhs-contact-card, .mission');
    const io=new IntersectionObserver(entries=>entries.forEach(entry=>{if(entry.isIntersecting){entry.target.classList.add('rhs-reveal','rhs-visible');io.unobserve(entry.target)}}),{threshold:.10,rootMargin:'0px 0px -35px 0px'});
    targets.forEach((el,i)=>{if(!el.classList.contains('rhs-reveal'))el.classList.add('rhs-reveal');el.classList.add('rhs-stagger-'+((i%4)+1));io.observe(el)});
  }
  document.addEventListener('click',function(e){
    const el=e.target.closest('a,button,input[type=submit],.btn,.button');if(!el||reduce)return;
    const rect=el.getBoundingClientRect();const size=Math.max(rect.width,rect.height)*1.5;
    const ripple=document.createElement('span');ripple.className='rhs-ripple';ripple.style.width=ripple.style.height=size+'px';
    ripple.style.left=(e.clientX-rect.left-size/2)+'px';ripple.style.top=(e.clientY-rect.top-size/2)+'px';
    if(getComputedStyle(el).position==='static')el.style.position='relative';el.classList.add('rhs-clickable');el.appendChild(ripple);setTimeout(()=>ripple.remove(),700);
  },{passive:true});
})();
