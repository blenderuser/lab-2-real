document.addEventListener('DOMContentLoaded', () => {
    const elements = document.querySelectorAll('body > *:not(script)');

    elements.forEach((el, index) => {
      el.style.opacity = '0';
      el.style.transform = 'translateY(15px)';
      el.style.transition = 'opacity 0.5s ease-out, transform 0.5s ease-out';

      setTimeout(() => {
        el.style.opacity = '1';
        el.style.transform = 'translateY(0)';
      }, 100 + index * 80);
    });

    
    const infoElements = document.querySelectorAll('#name, #capital, #population, #region, #subregion, #area, #flag');

    const observer = new MutationObserver((mutations) => {
      mutations.forEach((mutation) => {
        const target = mutation.target;
        
        if ((target.textContent && target.textContent.trim() !== '') || (target.getAttribute('src'))) {
          target.animate(
            [
              { opacity: 0, transform: 'translateY(10px)' },
              { opacity: 1, transform: 'translateY(0)' }
            ],
            {
              duration: 400,
              easing: 'ease-out',
              fill: 'forwards'
            }
          
            );
        
        }
      
    });
    });

    infoElements.forEach((el) => {
      observer.observe(el, {
        childList: true,
        characterData: true,
        subtree: true,
        attributes: true,
        attributeFilter: ['src']
      });
   
    });
  });