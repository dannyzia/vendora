<?php

namespace Shaqi\MobileDetect\Contracts;

interface BladeDirectiveInterface
{
    /**
     * Returns the Blade opening tag.
     *
     * @return string
     */
    public function openingTag();

    /**
     * Compiles the Blade opening.
     *
     * @return mixed
     */
    public function openingHandler($expression);

    /**
     * Returns the Blade closing tag.
     *
     * @return mixed
     */
    public function closingTag();

    /**
     * Compiles the Blade closing.
     *
     * @return mixed
     */
    public function closingHandler($expression);

    /**
     * Returns the Blade alternating tag.
     *
     * @return mixed
     */
    public function alternatingTag();

    /**
     * Compiles the Blade alternating tag.
     *
     * @return mixed
     */
    public function alternatingHandler($expression);
}
