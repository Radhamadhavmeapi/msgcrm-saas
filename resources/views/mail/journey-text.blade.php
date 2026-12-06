{!! $text !!}

@if ($button && $url){!! $button !!}: {!! $url !!}
@endif
@unless (str_contains($text, 'Team MsgCRM'))
Team MsgCRM
@endunless

--
{!! $footer !!}
Unsubscribe: {!! $unsubscribe !!}
