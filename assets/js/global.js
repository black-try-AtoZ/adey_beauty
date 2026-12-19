const menuToggle=document.getElementById('menuToggle');
const mainNav=document.getElementById('mainNav');
if(menuToggle&&mainNav){menuToggle.addEventListener('click',()=>mainNav.classList.toggle('open'));}
document.querySelectorAll('[data-confirm]').forEach(el=>el.addEventListener('click',e=>{if(!confirm(el.dataset.confirm||'Are you sure?'))e.preventDefault();}));
document.querySelectorAll('form[data-cart-add]').forEach(form=>form.addEventListener('submit',async event=>{
 event.preventDefault();
 const button=form.querySelector('button[type="submit"]');
 if(button)button.disabled=true;
 try{
  const response=await fetch(form.getAttribute('action'),{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},body:new FormData(form)});
  const result=await response.json();
    if(Number.isInteger(result.cart_count))document.querySelectorAll('.cart-count').forEach(count=>{count.textContent=result.cart_count;});
  const notice=document.getElementById('cart-notice');
  if(notice){notice.className='alert '+(response.ok&&result.success?'alert-success':'alert-error');notice.textContent=result.message||'Unable to update your cart.';notice.hidden=false;}
 }catch(error){
  const notice=document.getElementById('cart-notice');
  if(notice){notice.className='alert alert-error';notice.textContent='Unable to update your cart. Please try again.';notice.hidden=false;}
 }finally{
  if(button)button.disabled=false;
 }
}));

// Progressive reveal animation; content remains visible when JS is unavailable.
document.addEventListener('DOMContentLoaded', function () {
  var items = document.querySelectorAll('.reveal');
  if (!items.length) return;
  if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    items.forEach(function (item) { item.classList.add('is-visible'); });
    return;
  }
  document.documentElement.classList.add('motion-ready');
  var observer = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (entry.isIntersecting) {
        entry.target.classList.add('is-visible');
        observer.unobserve(entry.target);
      }
    });
  }, { threshold: 0.12, rootMargin: '0px 0px -30px 0px' });
  items.forEach(function (item) { observer.observe(item); });
});
