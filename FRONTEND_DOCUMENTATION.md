# Front-Office Documentation - eduCompus

## Overview
This document describes the complete front-office system created for the eduCompus Symfony project. The front-office provides a responsive, professional user experience for browsing products, managing shopping carts, processing orders, and account management.

## File Structure

### Base Layout
- `templates/frontend/base.html.twig` - Master layout template for all frontend pages
  - Responsive navbar with authentication checks
  - Auto-hiding sticky navigation
  - Custom gradient styling (purple-blue theme)
  - Flash message handling
  - Footer with links and social icons
  - Bootstrap 5 framework

### Marketplace & Products
- `templates/frontend/marketplace/index.html.twig` - Product listing page
  - Hero section with feature list
  - Search and filter controls (framework ready for JS)
  - Responsive product grid (4 cols → 1 col mobile)
  - Product cards with image, badges, price, and action buttons
  - Empty state handling

- `templates/frontend/produit/show.html.twig` - Single product detail page
  - Breadcrumb navigation
  - Large product image with fallback
  - Product information (title, badges, description, features)
  - Quantity selector and add-to-cart form
  - "Why choose us" benefits section
  - Related products section (framework ready)

### Shopping Cart & Checkout
- `templates/frontend/panier/index.html.twig` - Shopping cart page
  - Responsive items table (with image, price, quantity, subtotal)
  - Inline quantity update with sync button
  - Delete item functionality
  - Sticky order summary card
  - Price breakdown (subtotal, shipping, total)
  - Continue shopping and checkout buttons
  - Empty cart state

### Orders & Deliveries
- `templates/frontend/commande/index.html.twig` - Orders list page
  - Responsive order cards grid
  - Order information (ID, date, amount)
  - Status badges
  - Linked deliveries with address and status
  - Invoice modal (placeholder for PDF generation)
  - Empty orders state with shop link

- `templates/frontend/commande/show.html.twig` - Single order detail page
  - Breadcrumb navigation
  - Order status alert
  - Delivery timeline with icons and status indicators
  - Delivery address and date information
  - Order summary card
  - Support/help section
  - Invoice modal

### Authentication & Profile
- `templates/frontend/security/login.html.twig` - User login page
  - Email and password inputs with icons
  - "Remember me" checkbox
  - Error message handling
  - Social login framework (Google)
  - Link to registration

- `templates/frontend/registration/register.html.twig` - User registration page
  - Email input with validation
  - Full name field (if exists in form)
  - Password input with requirements
  - Terms acceptance checkbox
  - Error message handling
  - Social registration framework
  - Link back to login

- `templates/frontend/profile/profile.html.twig` - User profile page
  - Profile sidebar with avatar
  - Account information display
  - Statistics cards (order count, total spent)
  - Recent orders table with quick view
  - Security section (password change, 2FA)
  - Navigation to other profile sections

- `templates/frontend/profile/edit.html.twig` - Profile edit page
  - Editable personal information fields
  - Contact information (phone, birth date)
  - Delivery address fields
  - Avatar upload with preview
  - Success/error message handling
  - Account deletion in "Danger Zone"
  - Delete account confirmation modal

- `templates/frontend/security/change_password.html.twig` - Password change page
  - Current password verification
  - New password input with requirements
  - Password confirmation field
  - Security tips and best practices

### Error Pages
- `templates/frontend/error/error404.html.twig` - 404 Not Found page
  - Helpful message and suggestions
  - Quick navigation links
  - Styled error display matching frontend theme

- `templates/frontend/error/error500.html.twig` - 500 Server Error page
  - Apology message
  - Support contact information
  - Navigation options

## Features & Components

### Responsive Design
- Mobile-first approach using Bootstrap 5
- Adaptive grid layouts (4 cols desktop → 2 cols tablet → 1 col mobile)
- Touch-friendly buttons and inputs
- Responsive images with object-fit

### Image Handling
- All product images use Symfony's `asset()` function
- Format: `{{ asset('uploads/' ~ image_filename) }}`
- PNG/JPG/GIF/WebP support
- Automatic fallback to icon placeholder if image missing
- Object-fit: cover for consistent card sizing

### Authentication Integration
- Conditional navigation for authenticated vs anonymous users
- Login/Register links for anonymous users
- User profile access for authenticated users
- Logout functionality
- CSRF token protection on all forms

### Styling & Colors
- Primary gradient: `linear-gradient(135deg, #667eea 0%, #764ba2 100%)` (Blue-Purple)
- Secondary gradient: `linear-gradient(135deg, #f093fb 0%, #f5576c 100%)` (Pink-Red)
- Bootstrap color utilities
- Custom CSS classes: `btn-primary-custom`, `.auth-card`, `.product-card`
- Hover effects and transitions

### Forms & Validation
- Bootstrap form styling with input groups
- Icon prefixes for context
- Error message handling
- Inline validation hints
- CSRF token protection

## Route Integration

### Expected Routes
The following Symfony routes are referenced in templates:

**Home & Navigation**
- `app_home` - Homepage
- `app_marketplace` - Product listing

**Products**
- `app_produit_show` - Product detail (parameter: id)

**Checkout Flow**
- `app_panier_index` - Shopping cart list
- `app_panier_new` - Add to cart (POST target)
- `app_panier_update` - Update quantity (POST target)
- `app_panier_delete` - Remove from cart (POST target)

**Orders**
- `app_commande_index` - Orders list
- `app_commande_new` - Create new order (POST target)
- `app_commande_show` - Order detail (parameter: id)

**Authentication**
- `app_login` - Login page (POST target)
- `app_register` - Registration page (POST target)
- `app_logout` - Logout endpoint

**Profile**
- `app_profile` - View profile
- `app_profile_edit` - Edit profile (POST target)
- `app_profile_delete` - Delete profile (POST target)
- `app_change_password` - Change password page (POST target)

## Controller Integration Checklist

### Required Controllers
- [ ] `ProduitController` - Must implement product listing and detail views
- [ ] `PanierController` - Must implement cart management (CRUD operations)
- [ ] `CommandeController` - Must implement order management
- [ ] `SecurityController` - Must implement login/logout/register (usually auto-generated)
- [ ] `ProfileController` - Must implement profile view/edit/delete operations

### Method Requirements

**ProduitController**
- `marketplace()` → returns `frontend/marketplace/index.html.twig` with products
- `show(Produit $produit)` → returns `frontend/produit/show.html.twig`

**PanierController**
- `index()` → returns `frontend/panier/index.html.twig` with current user's panier items
- `new(Request $request)` → POST handler to add item (data: produit_id, quantite)
- `update(Request $request, Panier $panier)` → POST handler to update quantity
- `delete(Panier $panier)` → POST handler or link to remove item

**CommandeController**
- `index()` → returns `frontend/commande/index.html.twig` with user's commandes
- `new(Request $request)` → POST handler to create order from cart
- `show(Commande $commande)` → returns `frontend/commande/show.html.twig`

**ProfileController**
- `profile()` → returns `frontend/profile/profile.html.twig` with user data
- `edit(Request $request)` → returns `frontend/profile/edit.html.twig` and handles POST
- `delete(Request $request)` → handles POST to delete account
- `changePassword(Request $request)` → returns `frontend/security/change_password.html.twig` and handles POST

## Setup Instructions

### 1. Verify Route Configuration
Ensure all referenced routes exist in `config/routes.yaml` or controller attributes.

### 2. Update Twig Configuration
If not already configured, ensure `config/packages/twig.yaml` extends the frontend base template globally:

```yaml
twig:
    default_path: '%kernel.project_dir%/templates'
    paths:
        '%kernel.project_dir%/templates': ~
```

### 3. Configure Security
Update `config/packages/security.yaml` to properly handle login/register/profile routes:

```yaml
security:
    password_hashers:
        Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface: 'auto'
    
    providers:
        users_in_memory: { memory: null }
        # Or your User entity provider
    
    firewalls:
        dev:
            pattern: ^/(_(profiler|wdt)|css|images|js)/
            security: false
        main:
            lazy: true
            provider: users_in_memory
            # ... authentication configuration
            logout:
                path: app_logout
```

### 4. Test URLs
Visit these URLs to verify everything is working:
- http://localhost/accueil (home)
- http://localhost/marketplace (products)
- http://localhost/connexion (login)
- http://localhost/inscription (registration)
- http://localhost/profil (profile, requires authentication)

## Customization Guide

### Change Color Scheme
To change the primary gradient color, find and replace:
```
linear-gradient(135deg, #667eea 0%, #764ba2 100%)
```

For secondary:
```
linear-gradient(135deg, #f093fb 0%, #f5576c 100%)
```

### Add New Fields to Profile
Edit `templates/frontend/profile/edit.html.twig` and add new input groups:
```twig
<div class="mb-3">
    <label class="form-label fw-bold">New Field</label>
    <div class="input-group">
        <span class="input-group-text bg-light border-end-0">
            <i class="fas fa-icon text-muted"></i>
        </span>
        <input type="text" name="fieldName" class="form-control border-start-0" placeholder="Placeholder">
    </div>
</div>
```

### Modify Product Grid
In `templates/frontend/marketplace/index.html.twig`, change the grid:
```twig
{# Current: 4 cols desktop #}
<div class="row row-cols-1 row-cols-md-2 row-cols-lg-4 g-4">

{# Change to 3 cols #}
<div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">
```

### Add Custom CSS
Add CSS in the `<head>` section of `frontend/base.html.twig`:
```twig
<style>
    :root {
        --primary-color: #667eea;
        --secondary-color: #764ba2;
    }
    
    .custom-class {
        color: var(--primary-color);
    }
</style>
```

## Common Issues & Solutions

### Images Not Showing
- Verify image file exists in `public/uploads/`
- Check image filename matches database: `{{ asset('uploads/' ~ image) }}`
- Ensure Symfony cache is cleared: `php bin/console cache:clear`

### Form Not Submitting
- Verify route exists (check naming matches template `{{ path('route_name') }}`)
- Ensure CSRF token is present: `{{ csrf_token('form_name') }}`
- Check controller method signature matches form expectations

### Responsiveness Issues
- Use Bootstrap grid classes: `row-cols-1 row-cols-md-2 row-cols-lg-4`
- Test with DevTools responsive mode
- Check media queries in custom CSS

### Authentication Not Working
- Verify user is logged in: `{{ app.user }}`
- Check security firewall configuration
- Ensure login route name matches `app_login`

## Performance Optimization

### Image Optimization
```twig
{# Consider lazy loading #}
<img src="{{ asset('uploads/' ~ image) }}" loading="lazy" alt="Product">
```

### CSS Optimization
Replace inline styles with class definitions in `frontend/base.html.twig` `<style>` tag for better caching.

### Database Queries
- Use eager loading for related entities
- Consider pagination for large product/order lists
- Cache frequently accessed data

## Future Enhancements

### Recommended Updates
1. **Invoice Generation** - Implement PDF generation in modals
2. **Search Functionality** - Add AJAX-powered search with filters
3. **Product Reviews** - Allow users to rate and review products
4. **Wishlist** - Add product saving/favorites feature
5. **Order Tracking** - Real-time delivery status updates
6. **Email Notifications** - Order confirmation and shipping emails
7. **Payment Integration** - Stripe/PayPal checkout integration
8. **Analytics** - Track user behavior and conversion metrics

## Support & Troubleshooting

For more detailed Symfony documentation, visit:
- [Symfony Official Documentation](https://symfony.com/doc/current/index.html)
- [Bootstrap Documentation](https://getbootstrap.com/docs/)
- [Font Awesome Icons](https://fontawesome.com/icons)

Built with ❤️ using Symfony 8.0+ and Bootstrap 5
