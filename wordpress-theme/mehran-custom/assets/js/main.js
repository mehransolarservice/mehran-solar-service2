(() => {
  const button=document.querySelector('.mss-menu-toggle');
  const nav=document.querySelector('.mss-nav');
  if(button&&nav){
    const close=(focus=false)=>{button.setAttribute('aria-expanded','false');nav.classList.remove('is-open');document.body.classList.remove('mss-menu-open');if(focus)button.focus();};
    button.addEventListener('click',()=>{if(button.getAttribute('aria-expanded')==='true'){close();return;}button.setAttribute('aria-expanded','true');nav.classList.add('is-open');document.body.classList.add('mss-menu-open');});
    nav.querySelectorAll('a').forEach(a=>a.addEventListener('click',()=>close()));
    document.addEventListener('keydown',e=>{if(e.key==='Escape'&&button.getAttribute('aria-expanded')==='true')close(true);});
    document.addEventListener('click',e=>{if(button.getAttribute('aria-expanded')==='true'&&!nav.contains(e.target)&&!button.contains(e.target))close();});
  }
  const reduce=window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if(reduce)return;

  // Split only text nodes, preserving semantic tags, emphasis and line breaks.
  const splitWords=(root)=>{
    if(!root||root.dataset.mssSplit==='1')return;
    const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);
    const nodes=[];while(walker.nextNode())if(walker.currentNode.nodeValue.trim())nodes.push(walker.currentNode);
    let count=0;
    nodes.forEach(node=>{
      const fragment=document.createDocumentFragment();
      node.nodeValue.split(/(\s+)/).forEach(part=>{
        if(!part)return;
        if(/^\s+$/.test(part)){fragment.appendChild(document.createTextNode(part));return;}
        const span=document.createElement('span');span.className='mss-word-reveal';span.style.setProperty('--mss-word-index',count);span.style.setProperty('--mss-word-delay',(180+count*65)+'ms');count++;span.textContent=part;fragment.appendChild(span);
      });
      node.parentNode.replaceChild(fragment,node);
    });
    root.dataset.mssSplit='1';
  };
  splitWords(document.querySelector('.mss-hero h1'));
  document.querySelectorAll('.mss-section-heading h2,.mss-process h2,.mss-home-visit h2,.mss-final-cta h2').forEach(el=>splitWords(el));

  // Convert brand labels into a seamless, pause-on-hover marquee.
  const brandRow=document.querySelector('.mss-hero-brands .mss-container');
  if(brandRow&&!brandRow.querySelector('.mss-brand-marquee')){
    const labels=[...brandRow.querySelectorAll(':scope > b')];
    if(labels.length){
      const marquee=document.createElement('div');marquee.className='mss-brand-marquee';
      const track=document.createElement('div');track.className='mss-brand-marquee-track';
      labels.forEach(label=>track.appendChild(label));
      labels.forEach(label=>{const clone=label.cloneNode(true);clone.setAttribute('aria-hidden','true');track.appendChild(clone);});
      marquee.appendChild(track);brandRow.appendChild(marquee);
    }
  }

  const revealSelectors=['.mss-section-heading','.mss-service-card','.mss-process-grid>div','.mss-steps article','.mss-visit-grid>div','.mss-gallery img','.mss-final-cta .mss-container>*','.mss-footer-grid>*','.mss-page-heading','.mss-page-featured','.mss-entry-content>*','.mss-post-card'];
  const items=[...document.querySelectorAll(revealSelectors.join(','))];
  const grouped=new Map();
  items.forEach(el=>{
    el.classList.add('mss-reveal');
    const p=el.parentElement,n=grouped.get(p)||0;grouped.set(p,n+1);
    el.style.setProperty('--mss-reveal-delay',Math.min(n*100,500)+'ms');
  });
  document.documentElement.classList.add('mss-motion-ready');
  if('IntersectionObserver'in window){
    const observer=new IntersectionObserver(entries=>entries.forEach(entry=>{
      if(!entry.isIntersecting)return;
      entry.target.classList.add('is-visible');observer.unobserve(entry.target);
    }),{threshold:.12,rootMargin:'0px 0px -65px 0px'});
    items.forEach(el=>observer.observe(el));
  }else items.forEach(el=>el.classList.add('is-visible'));

  let raf=0;
  const updateMotion=()=>{
    raf=0;
    const max=Math.max(1,document.documentElement.scrollHeight-window.innerHeight);
    document.documentElement.style.setProperty('--mss-scroll-progress',(window.scrollY/max).toFixed(4));
    const hero=document.querySelector('.mss-hero-visual');
    if(hero&&window.scrollY<window.innerHeight*1.25){
      const y=window.scrollY;
      hero.style.setProperty('--mss-photo-y',(y*.055).toFixed(1)+'px');
      hero.style.setProperty('--mss-photo-x',(y*.012).toFixed(1)+'px');
      hero.style.setProperty('--mss-small-y',(y*-.035).toFixed(1)+'px');
      hero.style.setProperty('--mss-small-x',(y*-.012).toFixed(1)+'px');
      hero.style.setProperty('--mss-image-shift',(y*-.025).toFixed(1)+'px');
    }
    const steps=document.querySelector('.mss-steps');
    if(steps){
      const r=steps.getBoundingClientRect(),vh=window.innerHeight;
      const progress=Math.max(0,Math.min(1,(vh-r.top)/(r.height+vh*.25)));
      steps.style.setProperty('--mss-steps-progress',progress.toFixed(3));
      steps.querySelectorAll('article').forEach((article,i)=>{
        const ar=article.getBoundingClientRect();
        article.classList.toggle('is-active',ar.top<vh*.66&&ar.bottom>vh*.25);
      });
    }
  };
  window.addEventListener('scroll',()=>{if(!raf)raf=requestAnimationFrame(updateMotion);},{passive:true});
  window.addEventListener('resize',()=>{if(!raf)raf=requestAnimationFrame(updateMotion);},{passive:true});
  updateMotion();

  if(window.matchMedia('(hover:hover) and (pointer:fine)').matches){
    document.querySelectorAll('.mss-service-card,.mss-post-card').forEach(card=>{
      card.addEventListener('pointermove',e=>{
        const r=card.getBoundingClientRect(),x=(e.clientX-r.left)/r.width-.5,y=(e.clientY-r.top)/r.height-.5;
        card.style.setProperty('--mss-tilt-x',(-y*3).toFixed(2)+'deg');
        card.style.setProperty('--mss-tilt-y',(x*4).toFixed(2)+'deg');
        card.style.transform='perspective(900px) rotateX(var(--mss-tilt-x)) rotateY(var(--mss-tilt-y)) translateY(-8px)';
      });
      card.addEventListener('pointerleave',()=>{card.style.transform='';});
    });
  }
})();