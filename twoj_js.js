function myLoadHeader() 
{ 
    $(document).ready(function()
    { 
        $('#myHeader').load("header.php?v=" + new Date().getTime()); 
    }); 
}

document.addEventListener("DOMContentLoaded", function() {
    const visitorData = {
        rozdzielczosc_ekranu: window.screen.width + "x" + window.screen.height,
        rozdzielczosc_okna: window.innerWidth + "x" + window.innerHeight,
        kolory: window.screen.colorDepth,
        ciasteczka: navigator.cookieEnabled ? 'true' : 'false',
        java: navigator.javaEnabled() ? 'true' : 'false',
        jezyk: navigator.language,
        przegladarka: navigator.userAgent
    };

    fetch('track.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(visitorData)
    });
});