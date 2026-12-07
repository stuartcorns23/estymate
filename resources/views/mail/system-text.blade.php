{!! $heading !!}

@foreach ($textParagraphs as $paragraph)
{!! $paragraph !!}

@endforeach
{!! $button['label'] !!}: {!! $button['url'] !!}

@foreach ($textAfter ?? [] as $paragraph)
{!! $paragraph !!}

@endforeach
{!! $brand->name !!}
{!! config('app.url') !!}
