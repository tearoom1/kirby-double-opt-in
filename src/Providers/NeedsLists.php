<?php

namespace TearoomOne\DoubleOptIn\Providers;

/**
 * Marks a provider that cannot add a subscriber without at least one
 * list (group, recipient list); the plugin then requires `lists`.
 */
interface NeedsLists
{
}
