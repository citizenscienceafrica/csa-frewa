# FreWA (Freshwater Africa)

FreWA is a WordPress plugin for community freshwater monitoring. Trained volunteers record FreshWater Watch nitrate and phosphate classes, Secchi-tube turbidity, and ecological and hydrological conditions on a phone. Observations are saved on the phone and uploaded, without duplicates, when a connection returns. They are published at once under CC0 1.0, labelled "Unverified" until a reviewer validates them. No personal data are collected. The interface is in English, French and Kirundi (the Kirundi text is being reviewed by native speakers).

It was built for [Citizen Science Africa](https://citizenscienceafrica.org/frewa/), Bujumbura, Burundi, and runs inside an ordinary WordPress site with no separate server.

## Installation

Zip the `csa-frewa` folder and upload it through *Plugins, Add New Plugin, Upload Plugin* in WordPress (6.2 or later, PHP 7.4 or later), then activate it. Place the shortcodes `[frewa_form]`, `[frewa_map]`, `[frewa_records]`, `[frewa_stats]` and `[frewa_latest]` on pages. Details are in `csa-frewa/readme.txt`.

## Data

Records can be downloaded as CSV from the records page or read at `/wp-json/frewa/v1/observations`. Each class is exported with its lower and upper bounds in separate columns, together with the review status of the record.

## Citation

If you use this software, please cite it as described in `CITATION.cff`, and cite the paper:

Barutwanayo J, Genderukuri G, Irisa E, Spyker A, Nahimana F, Benimana CH and Ceccaroni L. Community freshwater monitoring in Burundi: an open, offline-first platform and first observations from the rivers and lakeshore of Bujumbura. Submitted to *Water SA*.

## Licence

GPL-2.0-or-later. Leaflet 1.9.4 (BSD-2-Clause) is bundled in `csa-frewa/assets/vendor/leaflet`.
