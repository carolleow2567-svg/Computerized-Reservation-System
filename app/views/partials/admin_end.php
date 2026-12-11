        </main>
    </div>
</div>
<script>
(() => {
 const toggle=document.getElementById('adminSidebarToggle'),side=document.getElementById('adminSidebar');
 if(!toggle||!side)return;
 const mobile=()=>window.matchMedia('(max-width:760px)').matches;
 const aria=()=>toggle.setAttribute('aria-expanded',mobile()?String(document.body.classList.contains('sidebar-mobile-open')):String(!document.body.classList.contains('sidebar-collapsed')));
 const sync=()=>{if(mobile())document.body.classList.remove('sidebar-collapsed');else document.body.classList.remove('sidebar-mobile-open');aria();};
 toggle.addEventListener('click',()=>{if(mobile())document.body.classList.toggle('sidebar-mobile-open');else document.body.classList.toggle('sidebar-collapsed');aria();});
 document.addEventListener('click',e=>{if(mobile()&&document.body.classList.contains('sidebar-mobile-open')&&!side.contains(e.target)&&!toggle.contains(e.target)){document.body.classList.remove('sidebar-mobile-open');aria();}});
 window.addEventListener('resize',sync);sync();
})();
</script>
