<section id="downloads" class="downloads">
    <h1>Downloads</h1>
    <p id="download-status" class="muted" role="status">Loading downloads…</p>
    <section id="download-player" hidden>
        <video class="player" playsinline controls></video>
        <div class="section-heading mt-3">
            <h2></h2>
            <button class="btn soft" type="button" aria-label="Close player"><x-icon name="close"/> Close</button>
        </div>
    </section>
    <div id="download-list"></div>
    <div class="empty" id="no-downloads" hidden>
        <x-icon name="download"/>
        <h2>No downloads yet</h2>
        <p>Choose Download below a video to watch it offline on this device.</p>
    </div>
    <template id="download-row">
        <article class="download-row">
            <button class="download-play" type="button">
                <div class="poster"><img alt=""><span></span></div>
                <div><h3></h3><small class="download-channel"></small><small class="download-size"></small></div>
            </button>
            <button type="button" class="icon-btn danger" title="Remove from downloads"><x-icon name="trash"/></button>
        </article>
    </template>
</section>
