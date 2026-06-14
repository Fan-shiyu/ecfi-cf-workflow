<?php
/**
 * Error page — shown when a token is missing, invalid, or belongs to a revoked collaborator.
 *
 * @package ECFI_CF_Workflow
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title>ECFI — Invalid Link</title>
	<style>
		*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

		body {
			font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
			font-size: 16px;
			line-height: 1.5;
			color: #1a1a1a;
			background: #f7f7f7;
			min-height: 100vh;
		}

		.ecfi-page {
			max-width: 700px;
			margin: 0 auto;
			padding: 0 20px 60px;
		}

		.ecfi-header {
			background: #5B1864;
			color: #fff;
			padding: 20px 0;
			margin: 0 -20px 40px;
			padding-left: 20px;
			padding-right: 20px;
		}

		.ecfi-header-inner {
			max-width: 700px;
			margin: 0 auto;
		}

		.ecfi-site-name {
			font-size: 13px;
			letter-spacing: 0.08em;
			text-transform: uppercase;
			opacity: 0.85;
			margin-bottom: 12px;
		}

		.ecfi-error-box {
			background: #fff;
			border: 1px solid #e0e0e0;
			border-radius: 5px;
			padding: 36px 28px;
		}

		.ecfi-error-box h1 {
			font-size: 22px;
			color: #5B1864;
			margin-bottom: 12px;
		}

		.ecfi-error-box p {
			color: #555;
			font-size: 15px;
		}

		.ecfi-footer {
			margin-top: 48px;
			padding-top: 20px;
			border-top: 1px solid #e0e0e0;
			font-size: 13px;
			color: #888;
			text-align: center;
		}

		.ecfi-footer a {
			color: #5B1864;
			text-decoration: none;
		}
	</style>
</head>
<body>
<div class="ecfi-page">

	<header class="ecfi-header">
		<div class="ecfi-header-inner">
			<p class="ecfi-site-name">Community Foundations</p>
		</div>
	</header>

	<main>
		<div class="ecfi-error-box">
			<h1>Invalid or expired link</h1>
			<p>This link is no longer valid. Please contact ECFI to request a new one.</p>
		</div>
	</main>

	<footer class="ecfi-footer">
		<a href="https://www.communityfoundations.eu/">communityfoundations.eu</a>
	</footer>

</div>
</body>
</html>
