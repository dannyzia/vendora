# Vendora Bangladesh - UI Components Reference

## COLOR PALETTE

### Primary Colors
```
Primary Orange:  #F5AB35  (Main brand color, CTAs)
Primary Dark:    #333333  (Text, headings)
Secondary:       #666666  (Body text)
Light Gray:      #F7F7F7  (Backgrounds)
Border Gray:     #E8E8E8  (Dividers, borders)
Success Green:   #5FAD56  (Success states, in stock)
Error Red:       #D9534F  (Errors, out of stock)
Warning Yellow:  #F0AD4E  (Warnings)
Info Blue:       #5BC0DE  (Information)
```

### Status Colors (Auction)
```
Active:      #5FAD56  (Green)
Ending Soon: #F0AD4E  (Amber) - Last 24 hours
Ended:       #999999  (Gray)
Sold:        #5BC0DE  (Blue)
```

### Status Colors (RFQ)
```
Published:   #5FAD56  (Green)
Expiring:    #F0AD4E  (Amber) - Last 3 days
Closed:      #999999  (Gray)
Awarded:     #5BC0DE  (Blue)
```

---

## TYPOGRAPHY

### Font Stack
```css
font-family: 'Work Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
```

### Type Scale
```
Hero Title:      36px / Bold / Line-height: 1.2
Page Title:      28px / Bold / Line-height: 1.3
Section Title:   24px / SemiBold / Line-height: 1.3
Card Title:      16px / Medium / Line-height: 1.4
Body Large:      16px / Regular / Line-height: 1.6
Body:            14px / Regular / Line-height: 1.6
Body Small:      13px / Regular / Line-height: 1.5
Caption:         12px / Regular / Line-height: 1.5
Price Large:     24px / Bold / Line-height: 1.2
Price Medium:    18px / Bold / Line-height: 1.2
Price Small:     16px / SemiBold / Line-height: 1.2
```

---

## BUTTONS

### Primary Button (Orange)
```css
.btn-primary {
    background: linear-gradient(to right, #F5AB35, #F8922A);
    color: #FFFFFF;
    border-radius: 4px;
    padding: 12px 24px;
    font-weight: 600;
    font-size: 14px;
    text-transform: uppercase;
    box-shadow: 0 2px 4px rgba(245, 171, 53, 0.3);
    transition: all 0.3s ease;
}
.btn-primary:hover {
    background: linear-gradient(to right, #E69A2A, #E88120);
    box-shadow: 0 4px 8px rgba(245, 171, 53, 0.4);
}
```

### Secondary Button (Outline)
```css
.btn-secondary {
    background: transparent;
    color: #333333;
    border: 2px solid #E8E8E8;
    border-radius: 4px;
    padding: 10px 22px;
    font-weight: 500;
}
.btn-secondary:hover {
    border-color: #F5AB35;
    color: #F5AB35;
}
```

### Bid Button (Special)
```css
.btn-bid {
    background: linear-gradient(to right, #5FAD56, #4A9A42);
    color: #FFFFFF;
    border-radius: 4px;
    padding: 14px 28px;
    font-weight: 700;
    text-transform: uppercase;
}
```

### Buy Now Button
```css
.btn-buy-now {
    background: #333333;
    color: #FFFFFF;
    border-radius: 4px;
    padding: 14px 28px;
    font-weight: 600;
}
```

---

## CARDS

### Product Card (Standard)
```css
.product-card {
    background: #FFFFFF;
    border: 1px solid #E8E8E8;
    border-radius: 8px;
    padding: 16px;
    transition: all 0.3s ease;
}
.product-card:hover {
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
    transform: translateY(-4px);
}
```

### Auction Card
```css
.auction-card {
    background: #FFFFFF;
    border: 1px solid #E8E8E8;
    border-radius: 8px;
    overflow: hidden;
}
.auction-card.ending-soon {
    border-color: #F0AD4E;
    animation: pulse 2s infinite;
}
.auction-card .timer {
    background: #333333;
    color: #FFFFFF;
    padding: 8px 12px;
    font-family: 'Roboto Mono', monospace;
}
```

### RFQ Card
```css
.rfq-card {
    background: #FFFFFF;
    border: 1px solid #E8E8E8;
    border-radius: 8px;
    padding: 20px;
    border-left: 4px solid #5FAD56;
}
```

---

## FORM ELEMENTS

### Input Field
```css
.form-input {
    border: 1px solid #E8E8E8;
    border-radius: 4px;
    padding: 12px 16px;
    font-size: 14px;
    transition: border-color 0.2s;
}
.form-input:focus {
    border-color: #F5AB35;
    box-shadow: 0 0 0 3px rgba(245, 171, 53, 0.1);
}
```

### Price Input (With Currency)
```css
.price-input-wrapper {
    display: flex;
    border: 1px solid #E8E8E8;
    border-radius: 4px;
    overflow: hidden;
}
.price-input-wrapper .currency {
    background: #F7F7F7;
    padding: 12px 16px;
    border-right: 1px solid #E8E8E8;
    color: #666666;
    font-weight: 500;
}
.price-input-wrapper input {
    flex: 1;
    border: none;
    padding: 12px 16px;
    font-size: 16px;
    font-weight: 600;
}
```

### Checkbox
```css
.checkbox {
    width: 20px;
    height: 20px;
    border: 2px solid #E8E8E8;
    border-radius: 4px;
}
.checkbox:checked {
    background: #F5AB35;
    border-color: #F5AB35;
}
```

### Select Dropdown
```css
.form-select {
    border: 1px solid #E8E8E8;
    border-radius: 4px;
    padding: 12px 40px 12px 16px;
    background: #FFFFFF url('dropdown-arrow.svg') no-repeat right 16px center;
}
```

---

## BADGES & TAGS

### Condition Badge
```css
.badge-new {
    background: #5FAD56;
    color: #FFFFFF;
    font-size: 10px;
    font-weight: 700;
    padding: 4px 8px;
    border-radius: 3px;
    text-transform: uppercase;
}
.badge-used {
    background: #F0AD4E;
    color: #FFFFFF;
}
.badge-refurbished {
    background: #5BC0DE;
    color: #FFFFFF;
}
```

### Status Badge
```css
.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 500;
}
.status-active {
    background: rgba(95, 173, 86, 0.1);
    color: #5FAD56;
}
.status-ended {
    background: rgba(153, 153, 153, 0.1);
    color: #999999;
}
```

### Quote Count Badge
```css
.quote-count {
    background: #333333;
    color: #FFFFFF;
    font-size: 12px;
    font-weight: 600;
    padding: 4px 10px;
    border-radius: 20px;
}
```

---

## COUNTDOWN TIMER

### Large Timer (Auction Detail)
```css
.countdown-large {
    display: flex;
    gap: 12px;
    justify-content: center;
}
.countdown-large .time-block {
    background: #333333;
    color: #FFFFFF;
    padding: 16px 20px;
    border-radius: 8px;
    text-align: center;
    min-width: 70px;
}
.countdown-large .time-block .number {
    font-size: 32px;
    font-weight: 700;
    font-family: 'Roboto Mono', monospace;
}
.countdown-large .time-block .label {
    font-size: 11px;
    text-transform: uppercase;
    opacity: 0.7;
    margin-top: 4px;
}
```

### Small Timer (Card)
```css
.countdown-small {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    color: #666666;
    font-size: 13px;
}
.countdown-small.urgent {
    color: #D9534F;
}
```

---

## TABLES (Quote Comparison)

### Comparison Table
```css
.comparison-table {
    border-collapse: collapse;
    width: 100%;
}
.comparison-table th {
    background: #F7F7F7;
    padding: 16px;
    text-align: left;
    font-weight: 600;
    border-bottom: 2px solid #E8E8E8;
}
.comparison-table td {
    padding: 14px 16px;
    border-bottom: 1px solid #E8E8E8;
    vertical-align: middle;
}
.comparison-table .highlight-lowest {
    background: rgba(95, 173, 86, 0.1);
    font-weight: 600;
}
.comparison-table .highlight-row {
    border-left: 4px solid #F5AB35;
}
```

---

## RATINGS

### Star Rating
```css
.star-rating {
    display: inline-flex;
    align-items: center;
    gap: 4px;
}
.star-rating .star {
    color: #FFD700;
    font-size: 14px;
}
.star-rating .star.empty {
    color: #E8E8E8;
}
.star-rating .value {
    margin-left: 4px;
    font-weight: 600;
    color: #333333;
}
```

### Seller Badge
```css
.seller-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 12px;
    background: #F7F7F7;
    border-radius: 20px;
}
.seller-badge .avatar {
    width: 24px;
    height: 24px;
    border-radius: 50%;
}
.seller-badge .name {
    font-weight: 500;
    color: #333333;
}
```

---

## SPACING SYSTEM

```
4px   - xs   (tight spacing)
8px   - sm   (small spacing)
12px  - md   (default spacing)
16px  - lg   (section spacing)
24px  - xl   (large spacing)
32px  - 2xl  (section gaps)
48px  - 3xl  (major sections)
64px  - 4xl  (page sections)
```

---

## RESPONSIVE BREAKPOINTS

```css
/* Mobile First */
/* xs: 0-575px (default) */

/* sm: Small devices */
@media (min-width: 576px) { }

/* md: Medium devices (tablets) */
@media (min-width: 768px) { }

/* lg: Large devices (laptops) */
@media (min-width: 992px) { }

/* xl: Extra large devices (desktops) */
@media (min-width: 1200px) { }

/* xxl: Extra extra large */
@media (min-width: 1400px) { }
```

---

## GRID SYSTEM

### Product Grid
```css
.product-grid {
    display: grid;
    gap: 20px;
    grid-template-columns: repeat(2, 1fr);  /* Mobile: 2 columns */
}
@media (min-width: 768px) {
    .product-grid {
        grid-template-columns: repeat(3, 1fr);  /* Tablet: 3 columns */
    }
}
@media (min-width: 992px) {
    .product-grid {
        grid-template-columns: repeat(4, 1fr);  /* Desktop: 4 columns */
    }
}
@media (min-width: 1200px) {
    .product-grid {
        grid-template-columns: repeat(5, 1fr);  /* Large: 5 columns */
    }
}
```

---

## ANIMATIONS

### Card Hover
```css
@keyframes cardHover {
    0% { transform: translateY(0); box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
    100% { transform: translateY(-4px); box-shadow: 0 8px 24px rgba(0,0,0,0.15); }
}
```

### Pulse (Ending Soon)
```css
@keyframes pulse {
    0% { border-color: #F0AD4E; }
    50% { border-color: #D9534F; }
    100% { border-color: #F0AD4E; }
}
```

### Countdown Flip
```css
@keyframes flip {
    0% { transform: rotateX(0deg); }
    50% { transform: rotateX(-90deg); }
    100% { transform: rotateX(0deg); }
}
```

### Bid Update
```css
@keyframes bidUpdate {
    0% { background-color: transparent; }
    50% { background-color: rgba(95, 173, 86, 0.2); }
    100% { background-color: transparent; }
}
```
