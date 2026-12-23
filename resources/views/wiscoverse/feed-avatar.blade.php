@php
    $photoUrl = $author?->profile_photo ? asset('storage/'.$author->profile_photo) : $author?->avatar;
@endphp
<span class="wis-avatar wis-profile-avatar" aria-hidden="true">
    <span>{{ mb_substr($author?->name ?? '?',0,1) }}</span>
    @if($photoUrl)<img src="{{ $photoUrl }}" alt="" loading="lazy" onerror="this.hidden=true">@endif
</span>