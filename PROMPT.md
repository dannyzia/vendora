# VendoraBangladesh Frontend Development Prompt

## Project Overview
Build a modern Next.js 14 frontend for VendoraBangladesh, a multivendor e-commerce platform with unique features including auctions and RFQ (Request for Quote) systems. The frontend will connect to an existing Laravel backend.

## Current Status

### Existing Laravel Backend
- **Location**: `c:\Users\callz\OneDrive\Documents\My Projects\SynologyDrive\Websites\VendoraBangladesh`
- **Stack**: Laravel 12, PHP 8.3, MySQL/PostgreSQL
- **Features Implemented**: User authentication, basic product management, vendor system
- **API Endpoints**: Need to be connected to new React frontend

### Available Template (Reference/Extract Components)
- **Location**: `d:\martfury-template\martfury_react_package\martfury-react-3.0.0.3\martfury-react-3.0.0.3`
- **Stack**: Next.js 14, React 18, Redux Toolkit, Ant Design 5
- **Purpose**: Extract UI components, layouts, and design patterns
- **Note**: Template uses Strapi CMS backend - we will NOT use this, only frontend components

## Technology Stack

### Frontend (New - To Be Built)
- **Framework**: Next.js 14.1+ (App Router)
- **Language**: JavaScript/TypeScript
- **UI Library**: React 18.2+
- **State Management**: Redux Toolkit (@reduxjs/toolkit)
- **UI Components**: Ant Design 5.15+
- **Styling**: SCSS/Sass modules
- **HTTP Client**: Axios
- **Image Carousel**: React Slick, Swiper
- **Gallery**: Lightgallery
- **Utils**: classnames, js-cookie, moment, qs
- **Deployment**: Vercel (free tier)

### Backend (Existing - Laravel)
- **Framework**: Laravel 12
- **Authentication**: Laravel Sanctum
- **API**: RESTful JSON API
- **Deployment**: Render (free tier)

### Third-Party Services
- **Images**: Cloudinary (free tier)
- **Database**: PostgreSQL (Supabase free tier) OR MongoDB (Atlas free tier)
- **Ads**: Google AdSense integration

## Core Features Required

### 1. Standard E-Commerce Features (WooCommerce equivalent)
- Product catalog with categories, brands, tags
- Shopping cart and wishlist
- Checkout process
- Order management
- Product search and filtering
- Product reviews and ratings
- User accounts (buyers and sellers)
- Responsive design (mobile, tablet, desktop)

### 2. Multivendor Features (Dokan Pro equivalent)
- Vendor registration and onboarding
- Vendor dashboard for:
  - Product management (CRUD)
  - Order management
  - Sales analytics
  - Store settings
  - Inventory management
- Vendor store pages (public-facing)
- Vendor reviews and ratings
- Commission system display

### 3. Auction System (UNIQUE FEATURE - Build from Scratch)
- **Buyer Auctions**: Buyers can create auctions to sell items without vendor registration
- **Seller Auctions**: Vendors can auction products
- Features needed:
  - Auction creation form (title, description, starting price, reserve price, duration)
  - Real-time or near-real-time bidding
  - Bid history display
  - Auto-bid functionality (optional)
  - Auction countdown timer
  - Winner notification
  - Auction status (active, ended, won, cancelled)
- Pages:
  - Auction listing page
  - Auction detail page with bidding
  - My Auctions (created)
  - My Bids (participated)

### 4. RFQ System (UNIQUE FEATURE - Build from Scratch)
- **RFQ Creation**:
  - Form-based RFQ creation
  - Excel/CSV file upload for bulk items
  - AI-powered form generation from uploaded Excel
  - Template library (pre-made RFQ templates)
  - Ability for buyers to create custom templates
- **RFQ Management**:
  - Buyer dashboard to view/manage RFQs
  - Seller dashboard to view and quote on RFQs
  - Quote comparison view (like Alibaba)
  - Quote acceptance/rejection
- **Features**:
  - Multiple sellers can quote on one RFQ
  - Side-by-side comparison table
  - Quote validity period
  - Terms and conditions attachment
  - Private/Public RFQ options

### 5. Advertisement System (UNIQUE FEATURE - Build from Scratch)
- **User-Purchased Ad Placements**:
  - Ad dashboard showing available ad slots
  - Each slot shows: location, price, dimensions, impressions estimate
  - Purchase flow for ad slots
  - Media upload (images, videos)
  - Ad campaign management (start/end dates, budget)
  - Analytics for purchased ads (views, clicks, CTR)
- **Ad Locations**:
  - Homepage banner
  - Category page sidebar
  - Product page sidebar
  - Search results page
  - Between product listings
- **Default Ads**:
  - When no user ad is purchased, show predefined platform images/texts
  - Fallback to Google AdSense in some slots
- **Admin Controls** (via Laravel backend):
  - Create/edit/delete ad slots
  - Set pricing
  - Approve/reject ad creatives
  - View ad revenue

### 6. Blog/Content Section
- Blog listing page
- Blog post detail page
- Categories and tags
- Author pages
- Related posts

### 7. Additional Pages
- About Us
- Contact Us
- FAQ
- Terms & Conditions
- Privacy Policy
- Return/Refund Policy
- Vendor Terms

## Project Structure

### Recommended Next.js App Directory Structure
```
vendora-bangladesh-frontend/
├── src/
│   ├── app/                          # Next.js App Router
│   │   ├── layout.jsx                # Root layout
│   │   ├── page.jsx                  # Homepage
│   │   ├── (auth)/                   # Auth group
│   │   │   ├── login/
│   │   │   ├── register/
│   │   │   └── forgot-password/
│   │   ├── products/
│   │   │   ├── page.jsx              # Product listing
│   │   │   ├── [slug]/               # Product detail
│   │   │   └── category/[slug]/
│   │   ├── cart/
│   │   ├── checkout/
│   │   ├── account/                  # Buyer account
│   │   │   ├── dashboard/
│   │   │   ├── orders/
│   │   │   ├── wishlist/
│   │   │   ├── addresses/
│   │   │   └── settings/
│   │   ├── vendor/                   # Vendor dashboard
│   │   │   ├── dashboard/
│   │   │   ├── products/
│   │   │   ├── orders/
│   │   │   ├── analytics/
│   │   │   └── settings/
│   │   ├── auctions/                 # UNIQUE
│   │   │   ├── page.jsx              # All auctions
│   │   │   ├── [id]/                 # Auction detail
│   │   │   ├── create/
│   │   │   ├── my-auctions/
│   │   │   └── my-bids/
│   │   ├── rfq/                      # UNIQUE
│   │   │   ├── page.jsx              # Browse RFQs
│   │   │   ├── [id]/                 # RFQ detail
│   │   │   ├── create/
│   │   │   ├── my-rfqs/
│   │   │   └── my-quotes/
│   │   ├── ads/                      # UNIQUE
│   │   │   ├── dashboard/
│   │   │   ├── purchase/
│   │   │   └── my-ads/
│   │   ├── stores/
│   │   │   └── [slug]/               # Vendor store pages
│   │   ├── blog/
│   │   │   ├── page.jsx
│   │   │   └── [slug]/
│   │   └── [...slug]/                # CMS pages
│   ├── components/
│   │   ├── layouts/                  # Extract from template
│   │   │   ├── Header.jsx
│   │   │   ├── Footer.jsx
│   │   │   ├── Sidebar.jsx
│   │   │   └── MobileMenu.jsx
│   │   ├── ecommerce/                # Extract from template
│   │   │   ├── ProductCard.jsx
│   │   │   ├── ProductGrid.jsx
│   │   │   ├── ProductFilter.jsx
│   │   │   ├── Cart/
│   │   │   └── Checkout/
│   │   ├── auction/                  # Build custom
│   │   │   ├── AuctionCard.jsx
│   │   │   ├── AuctionDetail.jsx
│   │   │   ├── BiddingForm.jsx
│   │   │   ├── BidHistory.jsx
│   │   │   └── AuctionTimer.jsx
│   │   ├── rfq/                      # Build custom
│   │   │   ├── RfqCard.jsx
│   │   │   ├── RfqForm.jsx
│   │   │   ├── RfqDetail.jsx
│   │   │   ├── QuoteForm.jsx
│   │   │   ├── QuoteComparison.jsx
│   │   │   └── ExcelUpload.jsx
│   │   ├── ads/                      # Build custom
│   │   │   ├── AdSlot.jsx
│   │   │   ├── AdDashboard.jsx
│   │   │   ├── AdPurchaseForm.jsx
│   │   │   └── AdAnalytics.jsx
│   │   ├── vendor/                   # Extract & customize
│   │   │   ├── VendorDashboard.jsx
│   │   │   └── VendorProductForm.jsx
│   │   ├── shared/                   # Extract from template
│   │   │   ├── Button.jsx
│   │   │   ├── Input.jsx
│   │   │   ├── Modal.jsx
│   │   │   ├── Loading.jsx
│   │   │   └── Pagination.jsx
│   │   └── ui/                       # Ant Design wrappers
│   ├── redux/                        # State management
│   │   ├── store.js
│   │   ├── slices/
│   │   │   ├── authSlice.js
│   │   │   ├── cartSlice.js
│   │   │   ├── productSlice.js
│   │   │   ├── auctionSlice.js
│   │   │   ├── rfqSlice.js
│   │   │   └── adSlice.js
│   │   └── middleware/
│   ├── services/                     # API integration
│   │   ├── api.js                    # Axios config
│   │   ├── auth.service.js
│   │   ├── product.service.js
│   │   ├── auction.service.js
│   │   ├── rfq.service.js
│   │   ├── ad.service.js
│   │   └── vendor.service.js
│   ├── hooks/                        # Custom React hooks
│   │   ├── useAuth.js
│   │   ├── useCart.js
│   │   ├── useAuction.js
│   │   └── useCountdown.js
│   ├── utilities/                    # Helper functions
│   │   ├── formatters.js
│   │   ├── validators.js
│   │   └── constants.js
│   ├── scss/                         # Global styles
│   │   ├── globals.scss
│   │   ├── variables.scss
│   │   └── mixins.scss
│   └── constants/                    # App constants
│       ├── routes.js
│       └── config.js
├── public/
│   ├── images/
│   ├── icons/
│   └── placeholders/
├── .env.local
├── .env.example
├── next.config.js
├── package.json
└── README.md
```

## Implementation Strategy

### Phase 1: Project Setup & Foundation (Week 1)
1. **Initialize Next.js Project**
   ```bash
   npx create-next-app@latest vendora-bangladesh-frontend
   # Choose: App Router, No TypeScript (or Yes), Tailwind optional, src/ directory YES
   ```

2. **Install Dependencies**
   ```bash
   npm install @reduxjs/toolkit react-redux axios antd sass classnames js-cookie moment react-slick swiper lightgallery ahooks
   ```

3. **Configure Environment**
   - Create `.env.local` with Laravel API URL
   - Set up Cloudinary credentials
   - Configure Google AdSense ID

4. **Set Up Redux Store**
   - Configure store with Redux Toolkit
   - Set up slices for auth, cart, products

5. **Create API Service Layer**
   - Axios instance with interceptors
   - Authentication token handling
   - Error handling middleware

### Phase 2: Extract & Adapt Template Components (Week 2-3)
1. **Copy Core Layout Components** from template:
   - Header/Navigation
   - Footer
   - Sidebar
   - Mobile menu
   - Main layout wrapper

2. **Extract Product Components**:
   - ProductCard
   - ProductGrid/List
   - ProductDetail
   - ProductFilter
   - ProductQuickView

3. **Extract Cart Components**:
   - Cart dropdown
   - Cart page
   - Cart item component

4. **Extract Account Components**:
   - Login/Register forms
   - Account dashboard
   - Order history

5. **Adapt API Calls**:
   - Replace Strapi API calls with Laravel API endpoints
   - Update data models to match Laravel backend
   - Test authentication flow

### Phase 3: Build Standard E-Commerce Features (Week 4-6)
1. **Homepage**
   - Hero slider
   - Featured products
   - Category grid
   - Deal of the day
   - Brand showcase

2. **Product Pages**
   - Category listing
   - Search results
   - Product detail with gallery
   - Related products
   - Reviews section

3. **Shopping Cart & Checkout**
   - Add to cart functionality
   - Cart management
   - Checkout form
   - Payment integration placeholder
   - Order confirmation

4. **User Account**
   - Dashboard
   - Order history
   - Addresses
   - Wishlist
   - Profile settings

### Phase 4: Vendor Dashboard (Week 7-8)
1. **Extract vendor components** from martfury-admin-react template
2. **Build Vendor Pages**:
   - Dashboard with analytics
   - Product management (CRUD)
   - Order management
   - Store settings
   - Inventory tracking

3. **Vendor Store Pages**:
   - Public vendor profile
   - Vendor products listing
   - Vendor reviews

### Phase 5: Auction System (Week 9-10) - CUSTOM BUILD
1. **Backend API Requirements** (Laravel):
   ```
   POST   /api/auctions              Create auction
   GET    /api/auctions              List auctions
   GET    /api/auctions/{id}         Get auction details
   POST   /api/auctions/{id}/bid     Place bid
   GET    /api/auctions/{id}/bids    Get bid history
   PATCH  /api/auctions/{id}         Update auction
   DELETE /api/auctions/{id}         Cancel auction
   GET    /api/my-auctions            User's auctions
   GET    /api/my-bids                User's bids
   ```

2. **Frontend Components**:
   - Auction listing page with filters
   - Auction detail with real-time bidding
   - Countdown timer (WebSocket or polling)
   - Bid history with animations
   - Create auction form
   - My Auctions dashboard
   - My Bids tracking

3. **Features**:
   - Auto-refresh bid updates (every 5-10 seconds)
   - Optimistic UI updates
   - Notification when outbid
   - Auction end handling

### Phase 6: RFQ System (Week 11-13) - CUSTOM BUILD
1. **Backend API Requirements** (Laravel):
   ```
   POST   /api/rfqs                  Create RFQ
   POST   /api/rfqs/from-excel       Create from Excel
   GET    /api/rfqs                  List RFQs
   GET    /api/rfqs/{id}             Get RFQ details
   POST   /api/rfqs/{id}/quotes      Submit quote
   GET    /api/rfqs/{id}/quotes      Get all quotes
   PATCH  /api/rfqs/{id}/quotes/{qid}/accept   Accept quote
   GET    /api/rfq-templates         Get templates
   POST   /api/rfq-templates         Create template
   ```

2. **Frontend Components**:
   - RFQ creation form with dynamic fields
   - Excel upload with preview
   - AI form generation (call Laravel endpoint)
   - Template library browser
   - RFQ listing (public/private)
   - RFQ detail page
   - Quote submission form
   - Quote comparison table
   - My RFQs dashboard
   - My Quotes dashboard

3. **Excel Processing**:
   - Use library like `xlsx` or `SheetJS`
   - Parse Excel client-side
   - Send to backend for AI processing
   - Display generated form for verification

### Phase 7: Advertisement System (Week 14-15) - CUSTOM BUILD
1. **Backend API Requirements** (Laravel):
   ```
   GET    /api/ad-slots              List available slots
   GET    /api/ad-slots/{id}         Get slot details
   POST   /api/ad-campaigns          Create campaign
   GET    /api/ad-campaigns          My campaigns
   PATCH  /api/ad-campaigns/{id}     Update campaign
   POST   /api/ad-campaigns/{id}/upload  Upload media
   GET    /api/ad-analytics/{id}     Campaign analytics
   ```

2. **Frontend Components**:
   - Ad slot browser (visual map)
   - Slot detail modal with pricing
   - Campaign creation wizard
   - Media uploader (Cloudinary)
   - Campaign dashboard
   - Analytics charts (ApexCharts)
   - Ad preview component

3. **Ad Display Components**:
   - `<AdSlot>` component for each location
   - Fallback to default images
   - Google AdSense integration
   - Click tracking
   - Impression tracking

### Phase 8: Blog & Content Pages (Week 16)
1. Extract blog components from template
2. Connect to Laravel CMS/blog system
3. Build page templates for:
   - Blog listing
   - Blog post
   - Static pages (About, Contact, etc.)

### Phase 9: Optimization & Polish (Week 17-18)
1. **Performance**:
   - Image optimization (next/image)
   - Code splitting
   - Lazy loading
   - Caching strategies

2. **SEO**:
   - Meta tags
   - Open Graph
   - Structured data
   - Sitemap generation

3. **Responsive Design**:
   - Test on mobile devices
   - Fix breakpoint issues
   - Touch-friendly interactions

4. **Accessibility**:
   - ARIA labels
   - Keyboard navigation
   - Screen reader testing

### Phase 10: Testing & Deployment (Week 19-20)
1. **Testing**:
   - Unit tests for utilities
   - Integration tests for API calls
   - E2E tests for critical flows

2. **Deployment**:
   - Deploy to Vercel
   - Configure environment variables
   - Set up CI/CD
   - Connect to production Laravel API

## Laravel Backend API Requirements

### Authentication Endpoints
```
POST   /api/register
POST   /api/login
POST   /api/logout
GET    /api/user
POST   /api/refresh-token
```

### Product Endpoints
```
GET    /api/products?page=1&category=&brand=&sort=
GET    /api/products/{slug}
POST   /api/products                      (Vendor)
PATCH  /api/products/{id}                 (Vendor)
DELETE /api/products/{id}                 (Vendor)
GET    /api/categories
GET    /api/brands
```

### Cart & Checkout
```
GET    /api/cart
POST   /api/cart/add
PATCH  /api/cart/update/{id}
DELETE /api/cart/remove/{id}
POST   /api/checkout
GET    /api/orders
GET    /api/orders/{id}
```

### Vendor Endpoints
```
GET    /api/vendors
GET    /api/vendors/{slug}
GET    /api/vendor/dashboard/stats
GET    /api/vendor/products
GET    /api/vendor/orders
POST   /api/vendor/register
```

### Auction Endpoints (see Phase 5)
### RFQ Endpoints (see Phase 6)
### Ad Endpoints (see Phase 7)

## Design System Guidelines

### Colors (Adapt from Template or Define New)
- Primary: #FD8D27 (Orange)
- Secondary: #00B853 (Green)
- Text: #333333
- Light Gray: #F5F5F5
- Border: #E0E0E0

### Typography
- Font Family: 'Inter', 'Segoe UI', sans-serif
- Headings: Bold, various sizes
- Body: Regular, 14-16px

### Spacing
- Use consistent spacing scale: 4px, 8px, 16px, 24px, 32px, 48px

### Components
- Follow Ant Design component patterns
- Customize Ant Design theme to match brand
- Ensure consistency across all pages

## Key Considerations

### 1. Monetization (No Cost for Users)
- All features are free for users
- Revenue from user-purchased ads
- Google AdSense in remaining slots
- Ensure ad system is prominent and easy to use

### 2. Performance on Free Tiers
- **Vercel**: Optimize build size, use ISR/SSG where possible
- **Render**: Minimize API calls, implement caching
- **Cloudinary**: Optimize image transformations, use thumbnails
- **Database**: Efficient queries, proper indexing

### 3. Real-time Features
- Auctions need near real-time updates
- Consider: Server-Sent Events (SSE) or polling (WebSocket may be costly)
- Implement optimistic UI updates

### 4. Excel Processing
- Client-side parsing with `xlsx` library
- Send parsed data to Laravel for AI processing
- Implement progress indicators for large files

### 5. Security
- CSRF protection
- XSS prevention
- Sanitize user inputs
- Secure file uploads
- Rate limiting

### 6. Mobile-First
- Design for mobile first
- Progressive enhancement for desktop
- Touch-friendly UI elements
- Fast loading on mobile networks

## Reference Materials

### Template Location
- **Main Template**: `d:\martfury-template\martfury_react_package\martfury-react-3.0.0.3\martfury-react-3.0.0.3`
- **Admin Template**: `d:\martfury-template\martfury_react_package\martfury-admin-react-3.0.0\martfury-admin-react-3.0.0`
- **Documentation**: https://nouthemes-1.gitbook.io/martfury-reactjs/

### What to Extract from Template
- Layout components (Header, Footer, Navigation)
- Product components (Card, Grid, Detail, Filter)
- Cart components
- Account/Dashboard layouts
- Vendor dashboard components
- Styling patterns and SCSS structure
- Redux store patterns
- API service structure

### What NOT to Use from Template
- Strapi API calls (replace with Laravel)
- Data models (adapt to Laravel schema)
- Authentication logic (use Laravel Sanctum)
- Any Strapi-specific code

## Development Guidelines

1. **Follow Template Patterns** for UI/UX consistency
2. **Use Ant Design Components** for rapid development
3. **Keep Components Small** and reusable
4. **API Service Layer** should abstract all backend calls
5. **Error Handling** should be consistent and user-friendly
6. **Loading States** for all async operations
7. **Form Validation** client-side and server-side
8. **Responsive Design** at every step
9. **Code Comments** for complex logic
10. **Git Commits** should be frequent and descriptive

## Success Criteria

- [ ] All standard e-commerce features working
- [ ] Vendor dashboard functional with product/order management
- [ ] Auction system live with bidding
- [ ] RFQ system with Excel upload working
- [ ] Ad system with purchase flow and analytics
- [ ] Responsive on mobile, tablet, desktop
- [ ] Fast loading times (<3s)
- [ ] SEO-friendly
- [ ] Deployed on Vercel
- [ ] Connected to Laravel backend on Render
- [ ] Images hosted on Cloudinary
- [ ] All free tier limits respected

## Questions to Address

1. **Payment Gateway**: Which payment provider? (Stripe, PayPal, SSLCommerz for Bangladesh)
2. **Real-time Updates**: WebSocket, SSE, or polling for auctions?
3. **AI for RFQ**: Which AI service? (OpenAI, Claude, local model)
4. **Image Optimization**: Cloudinary transformations strategy?
5. **Caching**: Redis or in-memory for free tier?
6. **Email**: Which service? (SendGrid, Mailgun, SES)
7. **Analytics**: Google Analytics, Plausible, or custom?

## Next Steps

1. Review this prompt and confirm approach
2. Set up new Next.js project
3. Extract initial components from template
4. Set up API service layer
5. Build authentication flow
6. Implement homepage
7. Continue through phases sequentially

---

**Note to AI Assistant**: This is a comprehensive project. Break down tasks into manageable chunks. Test frequently. Ask for clarification when Laravel API structure is unclear. Prioritize core e-commerce features before custom features (auction, RFQ, ads). Use the template as a reference but adapt to Laravel backend requirements.
