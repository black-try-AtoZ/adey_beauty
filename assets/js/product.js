const qty=document.getElementById('qty');if(qty){qty.addEventListener('change',()=>{if(Number(qty.value)<1)qty.value=1;});}
