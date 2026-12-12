{{-- The HTML comes from TemplateRenderer (Markdown with raw HTML stripped, values escaped) and is
     additionally isolated in a sandboxed iframe without scripts. --}}
<div class="space-y-2">
    <p><strong>Subject:</strong> {{ $rendered->subject }}</p>
    <iframe sandbox="" title="Preview" srcdoc="{{ $rendered->html }}" style="width:100%;min-height:18rem;border:1px solid rgba(128,128,128,.3);border-radius:.5rem;background:#fff"></iframe>
    <details><summary>Plain-text version</summary><pre class="text-xs whitespace-pre-wrap">{{ $rendered->text }}</pre></details>
</div>
