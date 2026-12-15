<?php

declare(strict_types=1);

/*
 * These checks enforce ADR 0001: the domain core is plain PHP that can be
 * understood and tested without Laravel.
 */
arch('the domain core does not depend on Laravel or the app layer')
    ->expect('Letterbridge\Domain')
    ->not->toUse(['Illuminate', 'Laravel', 'App']);

arch('the domain core uses strict types')
    ->expect('Letterbridge\Domain')
    ->toUseStrictTypes();

arch('domain classes are final unless they are exceptions meant to be extended')
    ->expect('Letterbridge\Domain')
    ->classes()
    ->toBeFinal()
    ->ignoring('Letterbridge\Domain\LetterbridgeException');

arch('no debugging calls are left in the code')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();
