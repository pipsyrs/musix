<x-mail::message>
# {{ __('One step to your library') }}

{{ __('Hi :name, thanks for joining :app.', ['name' => $name, 'app' => config('app.name')]) }}
{{ __('Confirm your email address so you can save songs and keep your library across devices.') }}

<x-mail::button :url="$url">
{{ __('Confirm email') }}
</x-mail::button>

{{ __('This link works for :minutes minutes. If you did not create an account, you can ignore this email.', ['minutes' => $minutes]) }}

<x-slot:subcopy>
{{ __('Button not working? Paste this link into your browser:') }}
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
