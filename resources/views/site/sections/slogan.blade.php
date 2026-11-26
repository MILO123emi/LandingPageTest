<section class="slogan" aria-label="Lema">
    <div class="wrap reveal">
        <strong><x-site.text :value="$content['text'] ?? ''" :section="$section" field="text" /></strong>
        @if (! empty($content['note']) || $editing)
            <span><x-site.text :value="$content['note'] ?? ''" :section="$section" field="note" /></span>
        @endif
    </div>
</section>
