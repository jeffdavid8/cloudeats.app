# Orders List Row Fix & Pulse Badge Animation - Customer Dashboard

## Problem 1: Order Cards Getting Stuck on Rows
The `div#orders-list.row` on the customer dashboard was not properly displaying the order cards in a responsive grid layout. The main issue: **cards with different heights were getting "stuck" on the previous row** when using Materialize's float-based grid system.

This happened because:
- Float-based layouts don't respect variable heights
- Shorter cards would "get trapped" next to taller cards
- Cards wouldn't wrap to the next line properly
- Visual layout looked broken and unbalanced

## Problem 2: Pulse Badge Animation Hidden
The pulse animation on the "Pending Confirmation" status badge (`span.new.badge.pulse`) was hidden beneath the card and only visible when hovering over the card.

This happened because:
- Materialize CSS set `z-index: -1` on the `.pulse::before` pseudo-element
- This positioned the animation BEHIND the card's background and content
- The card's overflow settings clipped the animation
- Only became visible on hover when the card's stacking context changed

## Solution 1: CSS Grid Layout
Replaced the float-based layout with **CSS Grid**, which natively handles variable-height items and automatically wraps them to new rows.

### Changes to Grid Layout

**Grid Container** (`#orders-list.row`):
```css
display: grid;
grid-template-columns: repeat(auto-fit, minmax(calc(33.3333% - 1.5rem), 1fr));
gap: 1.5rem;
```

**Column Styling** (`#orders-list.row .col`):
- Removed width constraints (now handled by grid)
- Uses `flex` for inner content alignment
- Padding reset to 0 (gap handles spacing)

**Responsive Media Queries**:
- Mobile (<600px): `1fr` (1 column)
- Tablet (600-991px): `repeat(2, 1fr)` (2 columns)
- Desktop (≥992px): `repeat(3, 1fr)` (3 columns)

## Solution 2: Pulse Badge Animation
Fixed the pulse animation visibility by:

1. **Changed z-index on pseudo-element**: From `-1` to `1` so the pulse renders in front
2. **Added overflow handling**: Set `overflow: visible` on badge and parent containers
3. **Proper z-index stacking**: Ensured `.nh-order-card` has proper stacking context
4. **Allow overflow**: Made sure `card-content` and `order-header` don't clip the animation

### CSS Changes
```css
.nh-order-card span.new.badge.pulse::before {
  z-index: 1 !important;
  overflow: visible !important;
}

.nh-order-card .card-content {
  overflow: visible !important;
  position: relative;
}

.nh-order-card .order-header {
  overflow: visible !important;
  position: relative;
}
```

## Why CSS Grid Is Better Than Floats

| Feature | Float | CSS Grid |
|---------|-------|----------|
| **Variable Heights** | ❌ Cards get stuck | ✅ Each card gets own row |
| **Wrapping** | ❌ Breaks on height differences | ✅ Automatic clean wrapping |
| **Spacing** | Requires padding hacks | ✅ Native `gap` property |
| **Responsiveness** | Needs many media queries | ✅ Single rule with breakpoints |
| **Alignment** | Manual work needed | ✅ Built-in alignment control |

## Browser Support
- Chrome/Edge 57+ (all modern versions)
- Firefox 52+ (all modern versions)
- Safari 10.1+ (all modern versions)
- Mobile browsers (iOS Safari 10.3+, Chrome Mobile)
- **No IE 11 support** (but content remains readable with fallback)

## Testing Checklist

### Grid Layout Tests
✅ **Mobile Layout**
- [ ] Cards display in 1 column on small phones
- [ ] No horizontal scrolling needed
- [ ] Proper padding and margins

✅ **Tablet Layout**
- [ ] Cards display in 2 columns on tablets
- [ ] Consistent spacing between cards
- [ ] Cards align to same heights (never "stuck")

✅ **Desktop Layout**
- [ ] Cards display in 3 columns on desktop
- [ ] Consistent gaps between all cards
- [ ] Cards with different heights wrap properly to next rows

✅ **Variable Heights Test**
- [ ] Add orders with different content lengths
- [ ] Verify no cards get "stuck" on left side
- [ ] Confirm clean wrapping to next row

✅ **Responsive Resizing**
- [ ] Resize browser window
- [ ] Verify columns adjust smoothly
- [ ] No layout glitches at breakpoints

### Pulse Animation Tests
✅ **Badge Visibility**
- [ ] "Pending Confirmation" badges have visible pulse animation
- [ ] Animation visible WITHOUT hovering over card
- [ ] Pulse effect is not clipped or hidden
- [ ] Animation remains smooth and continuous

✅ **Different Order States**
- [ ] Test with multiple pending orders
- [ ] Verify animation works on all badge types
- [ ] Check animation in different lighting/themes

✅ **Responsive Display**
- [ ] Badge animation visible on mobile
- [ ] Badge animation visible on tablet
- [ ] Badge animation visible on desktop

## Technical Details

### Grid Formula
```css
grid-template-columns: repeat(auto-fit, minmax(calc(33.3333% - 1.5rem), 1fr))
```
- `auto-fit`: Automatically fit as many columns as will fit
- `minmax()`: Each column is at least 1/3 width minus half the gap
- Flexible sizing ensures optimal use of space

### Gap Spacing
```css
gap: 1.5rem
```
- Applies between all cards (both horizontally and vertically)
- Equivalent to padding on each card side
- Cleaner than padding-based approaches

### Z-Index Stacking
The pulse animation now uses a proper stacking hierarchy:
```
z-index: 1  → badge (above card-content)
z-index: 1  → badge::before (animation visible)
z-index: 1  → card-content (doesn't clip animation)
```

## Files Modified
- `html/apps/neighborhub/css/customer.css` (Added ~65 lines of CSS)

## Related Files
- `html/css/materialize.css` (Original grid system reference)
- `html/apps/neighborhub/views/pages/customer/customer_dashboard.php` (HTML structure)
- `html/apps/neighborhub/css/neighborhub.css` (Global styles)

## Fallback Behavior
- Browsers without CSS Grid support will show minimal styling but content remains readable
- In practice, affects only very old browsers
- Pulse animation will still show (just the z-index adjustment)


