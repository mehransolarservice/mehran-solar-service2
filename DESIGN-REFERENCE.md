# Mehran Solar Service Manager — Approved Design Reference

Status: approved visual direction (reference screenshots supplied in the project conversation).
Target: implement on an isolated development branch first. Do not replace the current live PHP app or alter its database until the new build passes functional and deployment checks.

## Visual direction
- Clean, modern, mobile-first service-management interface.
- Palette: navy blue, white, and pale blue; restrained gold accent for brand emphasis and primary actions.
- White cards on a light blue/neutral background, clear typography, generous touch targets, consistent spacing.
- Responsive layouts must cover mobile, tablet, laptop, desktop, and larger screens.
- Keep navigation clear and consistent; on mobile use a fixed bottom navigation where appropriate.

## Role-specific screens
### Customer
- Brand header and English/Urdu language switch.
- Prominent “Book a repair” action.
- Call and WhatsApp contact actions.
- “My Jobs” list with readable job status and job detail access.
- Mobile bottom navigation.

### Technician
- Assigned jobs as the primary view.
- Clear job status and progress actions.
- Job details, customer contact, fault/diagnosis notes, parts used, and completion notes.
- Technician must only access jobs assigned to their authenticated account.

### Admin
- Dashboard overview and summary cards.
- Navigation for Overview, Bookings, Stock, Suppliers, Team, Brands, and Settings.
- Admin-only actions protected by server-side authorization, not by a client-side role switch.

## Functional and security acceptance criteria
- Customer, technician, and admin roles must be authenticated and enforced on the server.
- Never treat a UI role selector or localStorage value as authorization.
- Business records must be stored in a shared server database, not only browser localStorage.
- Validate inputs server-side; protect state-changing requests against CSRF; use secure password hashing and session handling.
- Keep audit history for job status changes, stock movements, quotation changes, and financial entries.
- Preserve existing live PHP app and its database while the replacement is developed and tested separately.
- Do not claim a visual change is complete until the deployed preview has been opened and visually checked at mobile and desktop widths.

## Delivery sequence
1. Build the new UI shell and role-specific responsive screens on this branch.
2. Implement authentication and server-enforced permissions.
3. Connect shared database persistence and migrate business workflows safely.
4. Test booking, job assignment/status, inventory, suppliers, quotations, and full accounting.
5. Verify mobile and desktop rendering and run build/type/security checks.
6. Deploy to a separate preview/staging location; only replace production after explicit approval.

## Business constraints
- Business: Mehran Solar Service And Inverter Repairing Center.
- Currency/timezone: PKR / Asia-Karachi.
- Do not offer lithium battery repair.
- Existing production app/database are protected during development.
