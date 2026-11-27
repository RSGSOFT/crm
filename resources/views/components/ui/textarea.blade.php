{{-- A text area. size="lg" is for long texts (a prompt, a knowledge document); mono shows them in a fixed-width font. --}}
@props(['error' => null, 'size' => 'md', 'mono' => false, 'rows' => null])
<textarea rows="{{ $rows ?? ($size === 'lg' ? 18 : 3) }}"
          {{ $attributes->class(['ui-control block w-full', 'leading-relaxed' => $size === 'lg', 'font-mono' => $mono]) }}
          @if ($error) @error($error) aria-invalid="true" @enderror @endif></textarea>
