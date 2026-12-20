<?php

namespace App\Livewire\Dashboard;

use App\Livewire\Tables\BasicTable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;

abstract class BasicResourceManagePage extends BasicTable
{
    public string $title = '';
    protected string $menu = 'user';

    abstract protected function authorizeAccess(): void;

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    /**
     * Checks again on every update, so a page left open stops working once the permission is taken away.
     */
    public function hydrate(): void
    {
        $this->authorizeAccess();
    }

    #[Layout('components.layout.admin')]
    public function render(): View
    {
        return view('livewire.dashboard.basic-resource-manage-page', ['menu' => $this->menu]);
    }
}
