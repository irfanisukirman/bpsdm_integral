@php([$activityIcon, $activityTone] = $iconOverride ?? \App\Support\LearningActivityIcon::for($iconActivity->type, $iconActivity))
<span class="learning-type-icon {{ $iconClass }}" data-tone="{{ $activityTone }}" aria-hidden="true"><i class="bx {{ $activityIcon }}"></i></span>
@once
    @push('css')
        <link rel="stylesheet" href="{{ asset('assets/css/learning-activity-icons.css') }}">
    @endpush
@endonce
