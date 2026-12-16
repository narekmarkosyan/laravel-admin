<?php

namespace Encore\Admin\Form\Field;

use Encore\Admin\Form\Field;

class Editor extends Field
{
    protected static $js = [
        'vendor/laravel-admin/editor.js',
    ];

    private array $classes = [];

    /**
     * Suggest CSS classes for elements inside the editor.
     *
     * @param string[] $classes
     */
    public function classes(array $classes): self
    {
        $this->classes = array_values($classes);

        return $this;
    }

    public function render()
    {
        // Jodit uses the textarea ID to track each row of a nested form.
        $this->id = $this->formatId($this->getErrorKey());
        $this->attribute('data-editor-upload', admin_url('editor/upload', [], request()->isSecure()));
        $this->attribute('data-editor-classes', json_encode($this->classes, JSON_THROW_ON_ERROR));

        return parent::render();
    }
}
