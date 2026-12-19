@foreach ($task->tags ?? [] as $tag)
    <a class="text-xs text-stone-600 hover:underline break-all" href="{{ route('search', ['q' => '#'.$tag]) }}">#{{ $tag }}</a>
@endforeach
