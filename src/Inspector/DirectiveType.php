<?php

namespace TemplateInspector;

enum DirectiveType: string
{
    case Bind = 'bind';
    case Repeat = 'repeat';
    case RBind = 'rbind';
    case Lookup = 'lookup';
    case Ignore = 'ignore';

    public static function fromKeyword(string $keyword): self
    {
        return match ($keyword) {
            'bind' => self::Bind,
            'repeat' => self::Repeat,
            'rbind' => self::RBind,
            'lookup' => self::Lookup,
            default => throw new \InvalidArgumentException(
                "Unknown directive keyword: {$keyword}"
            ),
        };
    }
}
