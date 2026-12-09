{{-- Profile photo, or the user's initials on a coloured disc. --}}
@props(['user', 'size' => 'size-8'])
@if ($url = $user->avatarUrl())
    <img src="{{ $url }}" alt="{{ $user->name }}" {{ $attributes->class([$size, 'shrink-0 rounded-full object-cover']) }}>
@else
    <span {{ $attributes->class([$size, 'flex shrink-0 items-center justify-center rounded-full bg-[#5bc0de] text-xs font-bold text-[#0b3946]']) }}>{{ $user->initials() }}</span>
@endif
