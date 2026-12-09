<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\Url;

/** « Afficher 10 / 50 / 100 » of an admin list (50 by default, kept in the URL). */
trait WithPerPage
{
    public const PER_PAGE_OPTIONS = [10, 50, 100];

    #[Url(as: 'par_page', except: 50)]
    public int|string $perPage = 50;

    /** The chosen size, or 50 when the URL holds anything else. */
    public function perPage(): int
    {
        return in_array((int) $this->perPage, self::PER_PAGE_OPTIONS, true) ? (int) $this->perPage : 50;
    }

    public function updatedPerPage(): void
    {
        $this->perPage = $this->perPage();
        $this->resetPage();
        if (property_exists($this, 'selected')) {
            $this->selected = [];
        }
    }
}
