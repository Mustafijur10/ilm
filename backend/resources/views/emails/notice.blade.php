<x-mail::message>
{{ $greeting }}

{{ $body }}

<x-mail::button :url="$url">
{{ __('notices.open') }}
</x-mail::button>
</x-mail::message>
