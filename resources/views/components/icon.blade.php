@props(['name'])
<svg aria-hidden="true" {{ $attributes->class('icon') }}><use href="{{ asset('assets/icons.svg') }}#{{ $name }}"/></svg>
