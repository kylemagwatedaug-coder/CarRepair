export const vehicleModelsByMake = {
  Toyota: ['Vios', 'Wigo', 'Innova', 'Fortuner', 'Hilux', 'Avanza', 'Raize', 'Veloz', 'Corolla Altis', 'Camry', 'Rush', 'Hiace', 'Yaris', 'RAV4'],
  Honda: ['Civic', 'City', 'Brio', 'BR-V', 'CR-V', 'HR-V', 'Jazz', 'Accord', 'Mobilio', 'Odyssey'],
  Mitsubishi: ['Mirage', 'Mirage G4', 'Xpander', 'Montero Sport', 'Strada', 'L300', 'Triton', 'Outlander'],
  Nissan: ['Almera', 'Navara', 'Terra', 'Urvan', 'Kicks', 'Livina', 'Juke', 'X-Trail', 'Patrol'],
  Ford: ['Ranger', 'Everest', 'Territory', 'EcoSport', 'Mustang', 'Explorer', 'Raptor'],
  Suzuki: ['Swift', 'Dzire', 'Ertiga', 'S-Presso', 'Celerio', 'Jimny', 'XL7', 'Carry', 'Vitara'],
  Hyundai: ['Accent', 'Reina', 'Tucson', 'Stargazer', 'Creta', 'Santa Fe', 'Staria', 'Elantra', 'Kona'],
  Kia: ['Soluto', 'Stonic', 'Seltos', 'Sportage', 'Carnival', 'Picanto', 'Sorento'],
  Mazda: ['Mazda2', 'Mazda3', 'Mazda6', 'CX-3', 'CX-30', 'CX-5', 'CX-8', 'CX-9', 'BT-50'],
  Isuzu: ['D-Max', 'mu-X', 'Traviz', 'Crosswind', 'N-Series'],
  Chevrolet: ['Spark', 'Sail', 'Tracker', 'Trailblazer', 'Colorado', 'Trax'],
  BMW: ['1 Series', '3 Series', '5 Series', 'X1', 'X3', 'X5', 'X7'],
  'Mercedes-Benz': ['A-Class', 'C-Class', 'E-Class', 'S-Class', 'GLA', 'GLC', 'GLE'],
}

export const vehicleMakes = [...Object.keys(vehicleModelsByMake), 'Other']
