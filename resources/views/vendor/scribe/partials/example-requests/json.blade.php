@php
    $url = rtrim($baseUrl, '/').'/'.ltrim($endpoint->boundUri, '/');
    if ($endpoint->cleanQueryParameters) {
        $url .= '?'.http_build_query($endpoint->cleanQueryParameters);
    }
@endphp
<pre><code class="language-http">{{ $endpoint->httpMethods[0] }} {{ $url }}
@foreach($endpoint->headers as $name => $value)
{{ $name }}: {{ $value }}
@endforeach
</code></pre>
@if($endpoint->cleanBodyParameters)
<pre><code class="language-json">{{ json_encode($endpoint->cleanBodyParameters, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code></pre>
@else
<blockquote>No request body.</blockquote>
@endif
