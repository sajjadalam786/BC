<h2>Sign in</h2>
<form method="post" class="stack"><?= $csrf ?>
    <input type="hidden" name="action" value="login">
    <label>Email <input type="email" name="email" required autocomplete="username" autofocus></label>
    <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn primary block">Sign in</button>
</form>
