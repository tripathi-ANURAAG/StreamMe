@props(['week'])
<section class="panel chart">
    <div class="section-heading"><h2>Views over the last 7 days</h2><strong>{{ number_format(array_sum($week)) }} total</strong></div>
    <div class="bars">
        @foreach($week as $day => $count)
            <div><span>{{ $count }}</span><i style="height: {{ 100 * $count / max(1, max($week)) }}px"></i>{{ $day }}</div>
        @endforeach
    </div>
</section>
