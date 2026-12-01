<x-mail::message>
{!! $body !!}

@if ($actionText && $actionUrl)
<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>
@endif
</x-mail::message>
