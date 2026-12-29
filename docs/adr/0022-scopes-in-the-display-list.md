# 0022 Scopes in the display list

- Status: Proposed
- Date: 2026-12-29
- Review: not yet

## Context

[0005](0005-display-list.md) made each page a flat list of drawing commands. Clipping to rounded corners, transforms, and `opacity` and `mix-blend-mode` on a box with its content apply to many commands at once, and the last two cannot be folded into each command: overlapping shapes would shine through each other.

## Decision

- The list stays flat, with pairs that nest properly: `BeginClip`/`EndClip`, `BeginTransform`/`EndTransform`, `BeginGroup`/`EndGroup`. Only the backend knows that they become saved graphics states and transparency groups.
- Coordinates inside a transform are those of the untransformed box. The backend moves links, destinations and bookmarks, which are not part of the drawing.
- A box with one of the effects is a layer: painted with everything inside it, after the other content of the layer around it, as CSS 2.2 appendix E orders stacking contexts.
- Groups are isolated, as CSS asks, and become form XObjects.
- A blurred shadow is many faint vector shapes, not a picture.

## Alternatives

| Option | Why not |
|---|---|
| A tree of commands | Every consumer of the list would have to walk it |
| Apply matrices and alpha to each command | Text, images and shadings would all need their own maths, and a group's opacity cannot be had that way |
| Blurred shadows as images made with gd | Different output with and without gd, and a resolution to choose |

## Consequences

- Whatever copies commands must keep pairs together.
- Limits bound what a viewer must hold: `maxGroupDepth`, `maxGroups` and `maxTransformDepth`. PDF/A allows 28 saved graphics states, so groups (counted twice, for the form) and transforms together take at most 20.
- Not handled: a gradient hint next to its stop, and repeating patterns far smaller than a pixel, are drawn only approximately.
- Destinations and bookmarks are added in tree order, already moved by the transforms, as layers are painted late.
- Inline elements are not layers, because their pieces are painted between other text. `opacity` and `mix-blend-mode` on them warn.
