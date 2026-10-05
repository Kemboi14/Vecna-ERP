<x-mail::message>
# Your Vecna workspaces

You (or someone using your address) asked for the workspaces linked to **{{ $email }}**.

@foreach ($workspaces as $workspace)
<x-mail::button :url="$workspace['url']">
{{ $workspace['name'] }}
</x-mail::button>
@endforeach

If you did not ask for this, you can ignore this e-mail.

Thanks,<br>
The Vecna team
</x-mail::message>
