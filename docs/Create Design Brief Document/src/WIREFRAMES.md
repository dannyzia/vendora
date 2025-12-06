# Vendora Bangladesh - Wireframes & Data Structure

## AUCTION - Data Fields

### Auction Object
```
{
  "id": 1,
  "name": "iPhone 14 Pro Max 256GB",
  "slug": "iphone-14-pro-max-256gb-abc123",
  "description": "Brand new sealed iPhone...",
  "image": "products/iphone14.jpg",
  "images": ["img1.jpg", "img2.jpg", "img3.jpg"],
  
  "starting_price": 85000.00,
  "reserve_price": 95000.00,      // Hidden from buyers
  "buy_now_price": 120000.00,     // Optional instant buy
  "current_bid": 92000.00,
  "min_bid_increment": 500.00,
  
  "start_time": "2024-12-05T10:00:00",
  "end_time": "2024-12-12T22:00:00",
  "auto_extend": true,            // Extend if bid in last 5 min
  
  "seller_type": "vendor",        // or "guest"
  "seller_name": "TechZone BD",
  "seller_rating": 4.8,
  
  "category": "Phones & Accessories",
  "condition": "new",             // new, used, refurbished
  "location": "Dhaka, Bangladesh",
  
  "bid_count": 15,
  "view_count": 234,
  "watch_count": 12,
  
  "status": "active",             // draft, pending, active, ended, sold, cancelled
  "reserve_met": false,
  
  "shipping_available": true,
  "shipping_cost": 150.00,
  
  "winner": null,
  "winning_bid": null
}
```

### Auction Card (Grid View)
```
┌─────────────────────────────────┐
│  ┌─────────────────────────┐   │
│  │                         │   │
│  │      PRODUCT IMAGE      │   │
│  │                         │   │
│  │   [NEW]                 │   │
│  └─────────────────────────┘   │
│                                 │
│  iPhone 14 Pro Max 256GB       │
│                                 │
│  Current Bid                    │
│  ৳92,000                       │
│                                 │
│  ⏱ 2d 5h 30m    👁 234  🔨 15  │
│                                 │
│  [    BID NOW    ]             │
│                                 │
│  ─────────────────────────     │
│  👤 TechZone BD  ⭐ 4.8        │
└─────────────────────────────────┘
```

### Auction Detail - Bidding Section
```
┌─────────────────────────────────────────────────┐
│                                                 │
│              ⏱ TIME REMAINING                   │
│    ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐        │
│    │  02  │ │  05  │ │  30  │ │  45  │        │
│    │ Days │ │ Hours│ │ Mins │ │ Secs │        │
│    └──────┘ └──────┘ └──────┘ └──────┘        │
│                                                 │
├─────────────────────────────────────────────────┤
│                                                 │
│  CURRENT BID                                    │
│  ৳92,000                        🔨 15 bids     │
│                                                 │
│  ⚠️ Reserve price not yet met                   │
│                                                 │
├─────────────────────────────────────────────────┤
│                                                 │
│  Your Bid (Min: ৳92,500)                       │
│  ┌─────────────────────────────────┐           │
│  │ ৳ 93,000                        │           │
│  └─────────────────────────────────┘           │
│                                                 │
│  ☐ Enable Auto-Bid                             │
│    Max: ┌──────────────────────┐               │
│         │ ৳ 100,000            │               │
│         └──────────────────────┘               │
│                                                 │
│  ┌─────────────────────────────────────────┐   │
│  │           🔨 PLACE BID                   │   │
│  └─────────────────────────────────────────┘   │
│                                                 │
│  ────────── OR ──────────                      │
│                                                 │
│  Buy Now: ৳120,000                             │
│  ┌─────────────────────────────────────────┐   │
│  │           🛒 BUY NOW                     │   │
│  └─────────────────────────────────────────┘   │
│                                                 │
└─────────────────────────────────────────────────┘
```

---

## RFQ - Data Fields

### RFQ Object
```
{
  "id": 1,
  "reference_number": "RFQ-ABC123XYZ",
  "title": "Office Furniture - 50 Desks & Chairs",
  "description": "Looking for office furniture...",
  
  "buyer_name": "ABC Corporation",
  "buyer_id": 123,
  
  "category": "Furniture",
  
  "quantity": 50,
  "quantity_unit": "sets",
  "target_price": 500000.00,      // Optional, can be hidden
  "currency": "BDT",
  
  "specifications": "Wooden desks, ergonomic chairs...",
  "custom_fields": [              // AI-generated fields
    {"name": "desk_size", "label": "Desk Size", "value": "120x60cm"},
    {"name": "chair_type", "label": "Chair Type", "value": "Ergonomic"},
    {"name": "color", "label": "Color Preference", "value": "Black/Grey"}
  ],
  
  "delivery_location": "Gulshan, Dhaka",
  "required_by": "2024-12-30",
  "shipping_terms": "Delivery to office required",
  
  "original_file": "rfq-files/furniture-list.xlsx",
  "parsed_data": {...},           // Extracted from XLS
  "ai_generated_form": {...},     // AI suggestions
  
  "published_at": "2024-12-05T10:00:00",
  "expires_at": "2024-12-20T23:59:59",
  
  "status": "published",          // draft, published, closed, awarded
  "quote_count": 8,
  "view_count": 45
}
```

### RFQ Quote Object
```
{
  "id": 1,
  "rfq_id": 1,
  "store_id": 5,
  "store_name": "Office Solutions BD",
  "store_rating": 4.6,
  
  "unit_price": 9500.00,
  "total_price": 475000.00,
  "currency": "BDT",
  
  "quantity_available": 50,
  "lead_time_days": 14,
  
  "shipping_cost": 5000.00,
  "shipping_method": "Truck delivery",
  
  "notes": "We can deliver within 2 weeks...",
  "specifications": {...},
  "custom_responses": {...},
  
  "valid_until": "2024-12-25",
  "attachments": ["catalog.pdf"],
  
  "status": "submitted"           // pending, submitted, shortlisted, accepted, rejected
}
```

### RFQ Card (Listing View)
```
┌─────────────────────────────────────────────────────────┐
│                                                         │
│  📋 RFQ-ABC123XYZ                     📍 Dhaka         │
│                                                         │
│  Office Furniture - 50 Desks & Chairs                  │
│                                                         │
│  📦 Quantity: 50 sets                                   │
│  💰 Target: ৳500,000                                   │
│  📅 Need by: Dec 30, 2024                              │
│                                                         │
│  ┌─────────────────────────────────────────────────┐   │
│  │ Furniture         │ ⏱ 15 days left │ 8 quotes   │   │
│  └─────────────────────────────────────────────────┘   │
│                                                         │
│  ┌───────────────────┐  ┌───────────────────────────┐  │
│  │   VIEW DETAILS    │  │   SUBMIT QUOTE            │  │
│  └───────────────────┘  └───────────────────────────┘  │
│                                                         │
└─────────────────────────────────────────────────────────┘
```

### Quote Comparison Table (Alibaba-style)
```
┌────────────────────────────────────────────────────────────────────────────────────┐
│  COMPARE QUOTES - RFQ-ABC123XYZ                                                    │
├────────────────────────────────────────────────────────────────────────────────────┤
│                                                                                    │
│  🏆 AI Recommendation: "Office Solutions BD offers best value with                 │
│     competitive pricing and fastest delivery time."                                │
│                                                                                    │
├──────────────────┬─────────────────┬─────────────────┬─────────────────────────────┤
│                  │ Office Solutions│ Furniture Hub   │ Quality Office              │
│                  │ BD ⭐ 4.6       │ ⭐ 4.2          │ ⭐ 4.8                       │
├──────────────────┼─────────────────┼─────────────────┼─────────────────────────────┤
│ Unit Price       │ ৳9,500         │ ৳9,200 🏷️LOWEST│ ৳10,500                     │
├──────────────────┼─────────────────┼─────────────────┼─────────────────────────────┤
│ Total Price      │ ৳475,000       │ ৳460,000       │ ৳525,000                    │
├──────────────────┼─────────────────┼─────────────────┼─────────────────────────────┤
│ Shipping         │ ৳5,000         │ ৳8,000         │ FREE 🚚                      │
├──────────────────┼─────────────────┼─────────────────┼─────────────────────────────┤
│ TOTAL            │ ৳480,000       │ ৳468,000       │ ৳525,000                    │
├──────────────────┼─────────────────┼─────────────────┼─────────────────────────────┤
│ Lead Time        │ 14 days ⚡FAST │ 21 days         │ 18 days                      │
├──────────────────┼─────────────────┼─────────────────┼─────────────────────────────┤
│ Valid Until      │ Dec 25         │ Dec 20          │ Dec 28                       │
├──────────────────┼─────────────────┼─────────────────┼─────────────────────────────┤
│ Qty Available    │ 50 ✓           │ 45 ⚠️          │ 60 ✓                         │
├──────────────────┼─────────────────┼─────────────────┼─────────────────────────────┤
│                  │ [💬 MESSAGE]   │ [💬 MESSAGE]   │ [💬 MESSAGE]                │
│                  │ [🏆 AWARD]     │ [🏆 AWARD]     │ [🏆 AWARD]                  │
└──────────────────┴─────────────────┴─────────────────┴─────────────────────────────┘
```

### Create RFQ - AI Upload Flow
```
┌─────────────────────────────────────────────────────────────────────────────────────┐
│                                                                                     │
│  CREATE NEW RFQ                                                         Step 1/3   │
│  ═══════════════════════════════════════════════════════════════════════════════   │
│                                                                                     │
│  📤 Upload Your Requirements                                                        │
│                                                                                     │
│  ┌─────────────────────────────────────────────────────────────────────────────┐   │
│  │                                                                             │   │
│  │                    ┌──────────────────────┐                                 │   │
│  │                    │   📄                 │                                 │   │
│  │                    │   XLS / CSV          │                                 │   │
│  │                    └──────────────────────┘                                 │   │
│  │                                                                             │   │
│  │              Drag & drop your file here                                     │   │
│  │                   or click to browse                                        │   │
│  │                                                                             │   │
│  │              Supported: .xlsx, .xls, .csv (Max 10MB)                       │   │
│  │                                                                             │   │
│  └─────────────────────────────────────────────────────────────────────────────┘   │
│                                                                                     │
│  🤖 Our AI will analyze your spreadsheet and automatically                         │
│     generate the RFQ form with all product details!                                │
│                                                                                     │
│  ─────────────────────── OR ───────────────────────                                │
│                                                                                     │
│  [  📝 Enter Details Manually  ]                                                   │
│                                                                                     │
└─────────────────────────────────────────────────────────────────────────────────────┘


┌─────────────────────────────────────────────────────────────────────────────────────┐
│                                                                                     │
│  CREATE NEW RFQ                                                         Step 2/3   │
│  ═══════════════════════════════════════════════════════════════════════════════   │
│                                                                                     │
│  ✅ File analyzed! We found 5 products                                              │
│                                                                                     │
│  ┌─ AI-SUGGESTED DETAILS ─────────────────────────────────────────────────────────┐│
│  │                                                                                ││
│  │  Title: Office Furniture - 50 Desks & Chairs        [Edit]                    ││
│  │                                                                                ││
│  │  Description: Request for office furniture including                          ││
│  │  executive desks and ergonomic chairs for new office setup...  [Edit]        ││
│  │                                                                                ││
│  │  Category: [Furniture ▼]                                                      ││
│  │                                                                                ││
│  └────────────────────────────────────────────────────────────────────────────────┘│
│                                                                                     │
│  ┌─ DETECTED PRODUCTS ────────────────────────────────────────────────────────────┐│
│  │ # │ Product Name         │ Quantity │ Unit    │ Specifications              │ ││
│  │───┼──────────────────────┼──────────┼─────────┼─────────────────────────────│ ││
│  │ 1 │ Executive Desk       │ 10       │ pieces  │ 160x80cm, Wooden            │ ││
│  │ 2 │ Standard Desk        │ 40       │ pieces  │ 120x60cm, MDF               │ ││
│  │ 3 │ Executive Chair      │ 10       │ pieces  │ Leather, High-back          │ ││
│  │ 4 │ Standard Chair       │ 40       │ pieces  │ Mesh, Ergonomic             │ ││
│  │ 5 │ Filing Cabinet       │ 5        │ pieces  │ 4-drawer, Metal             │ ││
│  └────────────────────────────────────────────────────────────────────────────────┘│
│                                                                                     │
│  [  ← Back  ]                                         [  Continue →  ]             │
│                                                                                     │
└─────────────────────────────────────────────────────────────────────────────────────┘
```

---

## Mobile Wireframes

### Auction Card (Mobile)
```
┌─────────────────────┐
│ ┌─────────────────┐ │
│ │                 │ │
│ │  PRODUCT IMAGE  │ │
│ │     [NEW]       │ │
│ └─────────────────┘ │
│                     │
│ iPhone 14 Pro Max   │
│ 256GB               │
│                     │
│ ৳92,000            │
│ Current Bid         │
│                     │
│ ⏱ 2d 5h | 🔨 15    │
│                     │
│ [ BID NOW ]         │
└─────────────────────┘
```

### RFQ Card (Mobile)
```
┌─────────────────────┐
│ 📋 RFQ-ABC123XYZ   │
│                     │
│ Office Furniture    │
│ 50 Desks & Chairs   │
│                     │
│ 📦 50 sets          │
│ 💰 ৳500,000        │
│ ⏱ 15 days left     │
│                     │
│ 8 quotes received   │
│                     │
│ [  VIEW  ] [QUOTE]  │
└─────────────────────┘
```

---

## Icon Reference

| Icon | Meaning |
|------|---------|
| 🔨 | Bids / Bidding |
| ⏱ | Time remaining |
| 👁 | Views |
| ⭐ | Rating |
| 📍 | Location |
| 📦 | Quantity |
| 💰 | Price / Budget |
| 📅 | Date |
| 📋 | RFQ |
| 🏆 | Winner / Award |
| ⚡ | Fast / Quick |
| 🚚 | Shipping |
| 💬 | Message |
| ✓ | Available / Complete |
| ⚠️ | Warning |

