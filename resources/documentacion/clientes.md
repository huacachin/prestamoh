Un cliente es la persona o la empresa a la que se le presta. Alrededor de él hay otras personas que el sistema también guarda —el copropietario del vehículo, el gerente de la empresa— y que no son clientes. Este capítulo dice quién es cada uno.

## Quién puede ser cliente

### Persona natural

Una persona que pide el préstamo a su nombre. Se identifica con **DNI** (8 dígitos) o con **CE**, el carné de extranjería (de 8 a 12 caracteres).

### Empresa

Un cliente que se identifica con **RUC** (11 dígitos). El préstamo es de la empresa, no de una persona, y por eso el sistema pide además a su gerente general, que es quien firma.

El sistema también trata como empresa a toda ficha cuyo número de documento tenga 11 dígitos y empiece en 10 o en 20, aunque diga DNI: así vinieron varias empresas del sistema anterior.

### Gerente general

La persona que representa a la empresa y firma por ella. Se registra dentro de la ficha de la empresa con sus propios datos (documento, sexo, nacionalidad, ocupación, estado civil y domicilio), porque el contrato los escribe.

Si la empresa cambia de gerente, el cambio se hace al generar el contrato, con «Cambiar gerente». El gerente anterior queda guardado como historial de la empresa.

## Titulares y personas relacionadas

### Titular

El cliente de verdad: tiene expediente, asesor y préstamos. Es el que aparece en el listado de clientes y en los reportes.

### Persona relacionada

Alguien que el sistema guarda porque figura junto a un titular, casi siempre como copropietario de su vehículo. No tiene expediente, asesor ni préstamos, y no aparece como fila propia en el listado ni en los reportes: se ve desde el titular.

Si más adelante esa persona pide un préstamo por su cuenta, pasa a ser titular en ese momento: recibe su número de expediente y sigue figurando como copropietaria donde ya lo era.

### Copropietario

La otra persona que es dueña del vehículo que se deja en garantía. Como el vehículo también es suyo, firma el contrato junto con el titular y responde por la deuda igual que él: en el contrato los dos son «los deudores».

En el listado, el titular que tiene copropietario lo muestra al pasar el cursor, con las placas que comparten.

### Aval (ya no se usa)

Término de antes, que hoy ya no se usa. El aval era una persona que respaldaba al cliente y se anotaba con su nombre, DNI, dirección y teléfono. Queda aquí solo como referencia, por si aparece en una ficha antigua.

## Estado del cliente

### Activo

El cliente con el que se trabaja: se le pueden hacer préstamos.

### Cesado

Un cliente que se dio de baja. Sale del listado de clientes y pasa a «Cliente Cesados». Sus préstamos, pagos y documentos se conservan tal cual.

A un cesado no se le puede hacer un préstamo nuevo: primero hay que volver a darlo de alta desde «Cliente Cesados».

## Datos de la ficha

### Expediente

El número que identifica al cliente en la empresa. Lo asigna el sistema en orden, uno por titular, y no se puede editar. No es lo mismo que el código del préstamo: un cliente tiene un solo expediente y puede tener muchos préstamos, cada uno con su código.

### Asesor

El usuario que atiende al cliente y responde por él. Aparece como «Ejecutivo / Asesor» en su ficha.

### Capital y línea de crédito

El **capital** es lo que el cliente declara tener. La **línea de crédito** es el 25 % de ese capital y la calcula el sistema. Es un dato de referencia para el asesor: no impide prestar más.

### Sexo, nacionalidad y estado civil

No son datos de adorno: el contrato los escribe. Del sexo depende que diga «el deudor» o «la deudora», y con la nacionalidad y el estado civil se presenta a la persona al inicio del contrato. Por eso son obligatorios y se llenan a mano: la consulta del DNI ya no los trae.

## T. Crédito

### Qué es el T. Crédito

El campo de la ficha que dice con qué garantía trabaja el cliente. De él dependen dos cosas:

- **Los pasos del expediente.** Solo a los clientes con garantía sobre un vehículo se les pide registrar el vehículo, emitir el contrato y sus anexos, constituir el SIGM e instalar el GPS. A los demás esos pasos les salen como «No aplica».
- **La carta de cobranza.** Cuando el cliente se atrasa, el requerimiento que se le envía menciona su garantía: el vehículo, el inmueble o ninguna.

### Valores del T. Crédito

Estas son las opciones que ofrece hoy la ficha y lo que el sistema entiende de cada una:

[[tabla:tipos-credito]]

- **SIGM** — el préstamo está respaldado por un vehículo, con una garantía mobiliaria inscrita en el SIGM.
- **Gar. Hip.** — el préstamo está respaldado por un inmueble, con una hipoteca.
- **Cred. Vehicular** — crédito vehicular. El sistema lo trata igual que un SIGM: pide vehículo, contrato, SIGM y GPS.
- **Alq.Ven.** — alquiler-venta. No lleva la garantía sobre vehículo ni la hipotecaria.

La letra del final dice cada cuánto paga el cliente: **M** mensual, **S** semanal, **D** diario. Así, «SIGM.M» es una garantía sobre vehículo con pago mensual y «Alq.Ven.D.» un alquiler-venta con pago diario.

### En ejecución

Un cliente cuyo T. Crédito termina en «-Ejecución» (por ejemplo «SIGM.S-Ejecución») es uno al que ya se le está ejecutando la garantía. La garantía va escrita delante a propósito: así el sistema sigue sabiendo si es vehículo o inmueble.

### Valores antiguos

Las fichas que vinieron del sistema anterior pueden tener un T. Crédito que ya no está en la lista, como «Demandado Casa» o «Sin Garantia». Se conservan al editar la ficha. El sistema los cuenta como «otra garantía», salvo los que empiezan con SIGM o con Gar. Hip.
