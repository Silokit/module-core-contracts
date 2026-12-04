<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Module;

/** Implemented by a module's Extension to declare its Admin pages (v12 §17). Pages are ids under the module's own name. */
interface ProvidesAdminPages
{
    /** @return list<AdminPage> */
    public function adminPages(): array;
}
