        </main>
    </div>
</div>
<script>
(() => {
 const menu=document.getElementById('adminSidebarToggle');
 const close=document.getElementById('adminSidebarClose');
 const side=document.getElementById('adminSidebar');
 if(!menu||!close||!side)return;
 const mobile=()=>window.matchMedia('(max-width:760px)').matches;
 const expanded=()=>mobile()?document.body.classList.contains('sidebar-mobile-open'):!document.body.classList.contains('sidebar-collapsed');
 const sync=()=>{
   if(mobile())document.body.classList.remove('sidebar-collapsed');
   else document.body.classList.remove('sidebar-mobile-open');
   const isOpen=expanded();
   menu.setAttribute('aria-expanded',String(isOpen));
   close.hidden=!isOpen;
 };
 const toggle=()=>{
   if(mobile())document.body.classList.toggle('sidebar-mobile-open');
   else document.body.classList.toggle('sidebar-collapsed');
   sync();
 };
 menu.addEventListener('click',toggle);
 close.addEventListener('click',toggle);
 document.addEventListener('click',e=>{
   if(mobile()&&expanded()&&!side.contains(e.target)&&!menu.contains(e.target)){
     document.body.classList.remove('sidebar-mobile-open');sync();
   }
 });
 window.addEventListener('resize',sync);
 sync();
})();
</script>
