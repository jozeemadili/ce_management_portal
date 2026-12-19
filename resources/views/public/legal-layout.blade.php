<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title') · My Church</title>
<style>
  body { font-family: -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; color: #1d1a14; background: #faf7f0; margin: 0; line-height: 1.6; }
  header { background: #0e1a33; color: #fff; padding: 22px 16px; }
  header .in, main { max-width: 820px; margin: 0 auto; }
  header h1 { margin: 0; font-size: 1.6rem; }
  header p { margin: 4px 0 0; color: #f6d58a; }
  main { padding: 20px 16px 48px; }
  h2 { color: #7a560d; margin-top: 1.8em; font-size: 1.2rem; }
  .card { background: #fff; border: 1px solid #eae1cc; border-radius: 12px; padding: 16px 18px; }
  .sw { background: #fff8e6; border-left: 4px solid #d9a93a; padding: 12px 14px; border-radius: 8px; }
  small, .muted { color: #5f5747; }
  a { color: #1e66f5; }
</style>
</head>
<body>
<header><div class="in"><h1>@yield('title')</h1><p>My Church app · Christ Embassy Tanzania</p></div></header>
<main>@yield('content')</main>
</body>
</html>
