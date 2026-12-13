<form class="search" role="search" action="{{ route('search') }}" autocomplete="off"
      @auth data-sync="{{ route('search.history') }}" data-recent="{{ auth()->user()->searchHistories()->latest('id')->limit(10)->pluck('query')->toJson() }}" @endauth>
    <input type="search" name="q" maxlength="255" aria-controls="recent-searches" aria-expanded="false" aria-label="Search videos and channels" placeholder="Search videos and channels" value="{{ is_string(request('q')) ? trim(request('q')) : '' }}">
    <button type="submit" aria-label="Search"><x-icon name="search"/></button>
    <div id="recent-searches" aria-label="Recent searches" hidden></div>
    <template id="recent-row">
        <div class="recent-row">
            <button type="button" class="recent-term"><x-icon name="history"/><span></span></button>
            <button type="button" class="recent-remove">Remove</button>
        </div>
    </template>
</form>
