@props(['id', 'link'])
<a href="{{ App\Support\Site::link($id) }}" class="hover:bg-mint-2 rounded-control flex min-h-11 gap-3 p-2 transition-colors"><x-icon :name="$link[0]" class="text-teal mt-0.5 size-5" /><span><span class="block font-medium">{{ $link[1] }}</span><span class="text-soft text-small block font-normal">{{ $link[2] }}</span></span></a>
