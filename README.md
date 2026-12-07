# NORDHAVEN — Modern Nordic Furniture E-Commerce Platform

A full-stack e-commerce storefront and admin management dashboard built with **PHP 8+**, **MySQL (PDO)**, **HTML5**, **CSS3**, **JavaScript**, and **PHPMailer**.

## Features

### Storefront
* **Room & Category Browsing:** Shop curated Nordic furniture collections by room and product category (`products.php`, `room.php`, `product.php`).
* **Product Variants & Cart:** Select product finishes, manage cart quantities, and calculate totals dynamically (`cart.php`).
* **Checkout & Payment Flows:** Supports Cash on Delivery (COD) and card checkout validation with automatic `pending` / `paid` order status mapping (`checkout.php`).
* **User Authentication & Account Recovery:** Secure registration, login, logout, and token-based password reset via email (`register.php`, `login.php`, `forgot_password.php`, `reset_password.php`).

### Admin Dashboard (`admin/`)
* **Order Management:** Filter orders by status, inspect line items and shipping details, and update order statuses (`admin/orders.php`).
* **Automated Customer Email Notifications:** Sends real-time SMTP email alerts via PHPMailer whenever an order status is updated to `Paid`, `Shipped`, `Delivered`, or `Cancelled`.
* **Catalog & Inventory Controls:** Manage products, variants, stock alerts, and store operations.

## Tech Stack
* **Backend:** PHP 8+, MySQL (PDO prepared statements)
* **Frontend:** HTML5, CSS3, Vanilla JavaScript (ES6+)
* **Email:** PHPMailer (SMTP / local log driver)

## Local Setup (XAMPP)

1. **Clone the repository** into your local web root (`htdocs`):
   ```bash
   git clone [https://github.com/aleena370/Nordhaven.git](https://github.com/aleena370/Nordhaven.git) nordhaven
