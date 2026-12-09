const apiKey = "rc_live_4c4c17992adf4443b6d8fb751ccea1d9";
    const url = "https://api.restcountries.com/countries/v5";
    
    const options = {
      headers: { "Authorization": "Bearer " + apiKey }
    };

    const select = document.getElementById("countrySelect");
    const errorText = document.getElementById("error");

    async function getCountries() {
        try {
        let offset = 0;
        let more = true;

        while (more) {
          const response = await fetch(
            url + "?response_fields=names.common&limit=100&offset=" + offset,
            options
          );
          const data = await response.json();

          if (!response.ok) {
            errorText.textContent = "Помилка: " + data.errors[0].message;
            return;
          }

          for (let i = 0; i < data.data.objects.length; i++) {
            const country = data.data.objects[i];
            const option = document.createElement("option");
            option.value = country.names.common;
            option.textContent = country.names.common;
            select.appendChild(option);
          }

          more = data.data.meta.more;
          offset = offset + 100;
        }

        getCountryInfo(select.value);
      } catch (error) {
        errorText.textContent = "Помилка завантаження списку: " + error.message;
      }
    }

    async function getCountryInfo(countryName) {
      try {
        errorText.textContent = "";

        const response = await fetch(
          url + "/names.common/" + encodeURIComponent(countryName),
          options
        );
        const data = await response.json();

        if (!response.ok) {
          errorText.textContent = "Помилка: " + data.errors[0].message;
          return;
        }

        const country = data.data.objects[0];

        let capital = "немає";
        if (country.capitals && country.capitals.length > 0) {
          capital = country.capitals[0].name;
        }

        document.getElementById("name").textContent = "Країна: " + country.names.common;
        document.getElementById("capital").textContent = "Столиця: " + capital;
        document.getElementById("population").textContent = "Населення: " + country.population;
        document.getElementById("region").textContent = "Регіон: " + country.region;
        document.getElementById("subregion").textContent = "Субрегіон: " + country.subregion;
        document.getElementById("area").textContent = "Площа: " + country.area.kilometers + " км²";
        document.getElementById("flag").src = country.flag.url_png;
      } catch (error) {
        errorText.textContent = "Помилка завантаження даних: " + error.message;
      }
    }

    select.addEventListener("change", function () {
      getCountryInfo(select.value);
    });

    getCountries();