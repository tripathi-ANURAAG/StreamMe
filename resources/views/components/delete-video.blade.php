<dialog id="delete-video" aria-labelledby="delete-title">
    <h2 id="delete-title">Delete video?</h2>
    <p>“<strong></strong>” will be removed from your channel and playlists.</p>
    <form method="POST" class="actions">
        @csrf @method('DELETE')
        <button class="btn soft" type="button" data-cancel autofocus>Cancel</button>
        <button class="btn btn-danger">Delete video</button>
    </form>
</dialog>
