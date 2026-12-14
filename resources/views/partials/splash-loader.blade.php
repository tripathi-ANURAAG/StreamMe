<style>
    #entry-splash { display:none; position:fixed; inset:0; z-index:9999; pointer-events:none; place-items:center;
        background:radial-gradient(ellipse at center,#321824,#090910 64%); color:#fff; }
    #entry-splash.entering { display:grid; animation:stream-out 2s ease-in forwards; }
    .splash-glass { border:1px solid #ffffff23; padding:36px 42px; border-radius:28px; background:linear-gradient(145deg,#ffffff14,#ffffff03); box-shadow:0 20px 80px #0005; }
    .splash-word { display:flex; align-items:center; gap:10px; font:bold clamp(24px,6vw,36px)/1 system-ui; letter-spacing:-1.7px; }
    .splash-word b { color:#ff354d; }
    .splash-mark { position:relative; animation:stream-pulse 1s ease-in-out infinite alternate; }
    .splash-mark:before { content:""; position:absolute; inset:18%; border-radius:50%; box-shadow:0 0 36px 12px #ff183787; z-index:-1; }
    .splash-track { height:3px; border-radius:2px; background:#ffffff26; margin-top:26px; overflow:hidden; }
    .splash-track:after { content:""; display:block; height:100%; transform-origin:left; background:linear-gradient(90deg,#ff1837,#ff7e91); animation:stream-fill 1.8s ease-in-out both; }
    @keyframes stream-fill { from {transform:scaleX(0)} to {transform:scaleX(1)} }
    @keyframes stream-pulse { from {opacity:.78; transform:scale(.94)} to {opacity:1; transform:scale(1.06)} }
    @keyframes stream-out { 90% {opacity:1} to {opacity:0; visibility:hidden} }
    @media (prefers-reduced-motion:reduce) { #entry-splash.entering { display:none; } }
</style>
<div id="entry-splash" aria-hidden="true">
    <div class="splash-glass">
        <div class="splash-word"><span class="splash-mark"><img width="48" height="38" src="{{ asset('assets/mark.svg') }}" alt=""></span><span>Stream<b>Me</b></span></div>
        <div class="splash-track"></div>
    </div>
</div>
<script>
    (() => {
        const overlay = document.getElementById('entry-splash');
        try {
            if (sessionStorage.getItem('streamme-entered') || matchMedia('(prefers-reduced-motion: reduce)').matches) {
                overlay.remove();
                return;
            }
            sessionStorage.setItem('streamme-entered', '1');
            overlay.classList.add('entering');
            overlay.addEventListener('animationend', event => {
                if (event.target === overlay) overlay.remove();
            });
        } catch { overlay.remove(); }
    })();
</script>
