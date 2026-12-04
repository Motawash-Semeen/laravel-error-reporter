{!! strtoupper($error->getLevel()) !!}: {!! $error->getTitle() ?: 'Error Report' !!}

@if ($error->getMessage())
{!! $error->getMessage() !!}

@endif
@if ($error->getLocation())
File: {!! $error->getLocation() !!}

@endif
@foreach ($error->getDetails() as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach
@foreach ($error->getPrevious() as $previous)

Caused by: {!! $previous['class'] !!}: {!! $previous['message'] !!} ({!! $previous['location'] !!})
@endforeach
@if ($error->getTrace())

Stack trace:
{!! $error->getTrace() !!}
@endif

Sent by Laravel Error Reporter - {!! $error->getOccurredAt() !!}
