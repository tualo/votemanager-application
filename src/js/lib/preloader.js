
window.onload = (event) => {
    if (document.querySelector('.cms-preloader'))
        document.querySelector('.cms-preloader').style.display = 'none';

    // nur für Formulare den Preloader anzeigen, welche die 
    // klasse "use-cms-preloader" haben
    document.querySelectorAll('form.use-cms-preloader').forEach((f) => {
        console.log('Form with preloader detected');
        f.onsubmit = showPreloader;
    })
};

showPreloader = () => {
    console.log('Showing preloader');
    if (document.querySelector('.cms-preloader')) {
        document.querySelector('.cms-preloader').style.display = 'flex';
        document.querySelector('.cms-preloader').classList.add("fade-in-image");
    }
}

