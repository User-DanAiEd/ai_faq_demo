# Simple AI Customer Support Assistant (PHP 8 + Using Gemini API KEY)

A lightweight, dark-themed customer support web application built with native PHP 8, PDO (MySQL), and cURL. It answers user questions strictly based on a local `faq.txt` knowledge base using the Google Gemini API and stores all conversations in a MySQL database.

## Features
- **AI Responses:** Uses prompt engineering from my local `faq.txt` file.
- **Conversation History:** Automatically saves all questions, AI responses, and timestamps into MySQL via PDO.

## Setup Instructions
1. Clone this repository into your local web server directory (e.g., `C:\xampp\htdocs\ai-faq`).
2. Create a MySQL database (e.g., `test`) and create a `tickets` table with columns: `id` (INT, AUTO_INCREMENT), `questions` (TEXT), `answers` (TEXT), and `created_at` (TIMESTAMP).
3. Copy `config.example.php` to `config.php` and add own MySQL credentials and Gemini API key.
4. Start Apache and MySQL in XAMPP and open `http://localhost/ai-faq/` in the browser.
