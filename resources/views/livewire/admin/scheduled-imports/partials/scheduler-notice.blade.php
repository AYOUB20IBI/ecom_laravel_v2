@unless ($schedulerRunning)
    <div class="mb-4 rounded-xl border border-attention-ink/30 bg-attention-bg px-4 py-3 text-sm">
        <p class="font-semibold text-attention-ink">Le planificateur ne tourne pas : les tâches ne se lanceront pas toutes seules.</p>
        <p class="mt-1 text-ink">
            Sur le serveur, ajoutez la tâche cron <code class="rounded bg-white px-1.5 py-0.5 font-mono text-xs">* * * * * cd {{ base_path() }} &amp;&amp; php artisan schedule:run</code>
            et gardez le worker de la queue actif (<code class="rounded bg-white px-1.5 py-0.5 font-mono text-xs">php artisan queue:work</code>).
            En local : <code class="rounded bg-white px-1.5 py-0.5 font-mono text-xs">php artisan schedule:work</code>.
            Le bouton « Exécuter » fonctionne avec la queue seule.
        </p>
    </div>
@endunless
