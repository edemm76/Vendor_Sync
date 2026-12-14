/*
   Licensed to the Apache Software Foundation (ASF) under one or more
   contributor license agreements.  See the NOTICE file distributed with
   this work for additional information regarding copyright ownership.
   The ASF licenses this file to You under the Apache License, Version 2.0
   (the "License"); you may not use this file except in compliance with
   the License.  You may obtain a copy of the License at

       http://www.apache.org/licenses/LICENSE-2.0

   Unless required by applicable law or agreed to in writing, software
   distributed under the License is distributed on an "AS IS" BASIS,
   WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
   See the License for the specific language governing permissions and
   limitations under the License.
*/
$(document).ready(function() {

    $(".click-title").mouseenter( function(    e){
        e.preventDefault();
        this.style.cursor="pointer";
    });
    $(".click-title").mousedown( function(event){
        event.preventDefault();
    });

    // Ugly code while this script is shared among several pages
    try{
        refreshHitsPerSecond(true);
    } catch(e){}
    try{
        refreshResponseTimeOverTime(true);
    } catch(e){}
    try{
        refreshResponseTimePercentiles();
    } catch(e){}
});


var responseTimePercentilesInfos = {
        data: {"result": {"minY": 318.0, "minX": 0.0, "maxY": 723.0, "series": [{"data": [[0.0, 318.0], [0.1, 318.0], [0.2, 318.0], [0.3, 318.0], [0.4, 318.0], [0.5, 318.0], [0.6, 318.0], [0.7, 318.0], [0.8, 318.0], [0.9, 318.0], [1.0, 325.0], [1.1, 325.0], [1.2, 325.0], [1.3, 325.0], [1.4, 325.0], [1.5, 325.0], [1.6, 325.0], [1.7, 325.0], [1.8, 325.0], [1.9, 325.0], [2.0, 330.0], [2.1, 330.0], [2.2, 330.0], [2.3, 330.0], [2.4, 330.0], [2.5, 330.0], [2.6, 330.0], [2.7, 330.0], [2.8, 330.0], [2.9, 330.0], [3.0, 333.0], [3.1, 333.0], [3.2, 333.0], [3.3, 333.0], [3.4, 333.0], [3.5, 333.0], [3.6, 333.0], [3.7, 333.0], [3.8, 333.0], [3.9, 333.0], [4.0, 338.0], [4.1, 338.0], [4.2, 338.0], [4.3, 338.0], [4.4, 338.0], [4.5, 338.0], [4.6, 338.0], [4.7, 338.0], [4.8, 338.0], [4.9, 338.0], [5.0, 343.0], [5.1, 343.0], [5.2, 343.0], [5.3, 343.0], [5.4, 343.0], [5.5, 343.0], [5.6, 343.0], [5.7, 343.0], [5.8, 343.0], [5.9, 343.0], [6.0, 347.0], [6.1, 347.0], [6.2, 347.0], [6.3, 347.0], [6.4, 347.0], [6.5, 347.0], [6.6, 347.0], [6.7, 347.0], [6.8, 347.0], [6.9, 347.0], [7.0, 354.0], [7.1, 354.0], [7.2, 354.0], [7.3, 354.0], [7.4, 354.0], [7.5, 354.0], [7.6, 354.0], [7.7, 354.0], [7.8, 354.0], [7.9, 354.0], [8.0, 366.0], [8.1, 366.0], [8.2, 366.0], [8.3, 366.0], [8.4, 366.0], [8.5, 366.0], [8.6, 366.0], [8.7, 366.0], [8.8, 366.0], [8.9, 366.0], [9.0, 385.0], [9.1, 385.0], [9.2, 385.0], [9.3, 385.0], [9.4, 385.0], [9.5, 385.0], [9.6, 385.0], [9.7, 385.0], [9.8, 385.0], [9.9, 385.0], [10.0, 388.0], [10.1, 388.0], [10.2, 388.0], [10.3, 388.0], [10.4, 388.0], [10.5, 388.0], [10.6, 388.0], [10.7, 388.0], [10.8, 388.0], [10.9, 388.0], [11.0, 394.0], [11.1, 394.0], [11.2, 394.0], [11.3, 394.0], [11.4, 394.0], [11.5, 394.0], [11.6, 394.0], [11.7, 394.0], [11.8, 394.0], [11.9, 394.0], [12.0, 398.0], [12.1, 398.0], [12.2, 398.0], [12.3, 398.0], [12.4, 398.0], [12.5, 398.0], [12.6, 398.0], [12.7, 398.0], [12.8, 398.0], [12.9, 398.0], [13.0, 406.0], [13.1, 406.0], [13.2, 406.0], [13.3, 406.0], [13.4, 406.0], [13.5, 406.0], [13.6, 406.0], [13.7, 406.0], [13.8, 406.0], [13.9, 406.0], [14.0, 407.0], [14.1, 407.0], [14.2, 407.0], [14.3, 407.0], [14.4, 407.0], [14.5, 407.0], [14.6, 407.0], [14.7, 407.0], [14.8, 407.0], [14.9, 407.0], [15.0, 408.0], [15.1, 408.0], [15.2, 408.0], [15.3, 408.0], [15.4, 408.0], [15.5, 408.0], [15.6, 408.0], [15.7, 408.0], [15.8, 408.0], [15.9, 408.0], [16.0, 411.0], [16.1, 411.0], [16.2, 411.0], [16.3, 411.0], [16.4, 411.0], [16.5, 411.0], [16.6, 411.0], [16.7, 411.0], [16.8, 411.0], [16.9, 411.0], [17.0, 413.0], [17.1, 413.0], [17.2, 413.0], [17.3, 413.0], [17.4, 413.0], [17.5, 413.0], [17.6, 413.0], [17.7, 413.0], [17.8, 413.0], [17.9, 413.0], [18.0, 416.0], [18.1, 416.0], [18.2, 416.0], [18.3, 416.0], [18.4, 416.0], [18.5, 416.0], [18.6, 416.0], [18.7, 416.0], [18.8, 416.0], [18.9, 416.0], [19.0, 421.0], [19.1, 421.0], [19.2, 421.0], [19.3, 421.0], [19.4, 421.0], [19.5, 421.0], [19.6, 421.0], [19.7, 421.0], [19.8, 421.0], [19.9, 421.0], [20.0, 424.0], [20.1, 424.0], [20.2, 424.0], [20.3, 424.0], [20.4, 424.0], [20.5, 424.0], [20.6, 424.0], [20.7, 424.0], [20.8, 424.0], [20.9, 424.0], [21.0, 424.0], [21.1, 424.0], [21.2, 424.0], [21.3, 424.0], [21.4, 424.0], [21.5, 424.0], [21.6, 424.0], [21.7, 424.0], [21.8, 424.0], [21.9, 424.0], [22.0, 426.0], [22.1, 426.0], [22.2, 426.0], [22.3, 426.0], [22.4, 426.0], [22.5, 426.0], [22.6, 426.0], [22.7, 426.0], [22.8, 426.0], [22.9, 426.0], [23.0, 427.0], [23.1, 427.0], [23.2, 427.0], [23.3, 427.0], [23.4, 427.0], [23.5, 427.0], [23.6, 427.0], [23.7, 427.0], [23.8, 427.0], [23.9, 427.0], [24.0, 427.0], [24.1, 427.0], [24.2, 427.0], [24.3, 427.0], [24.4, 427.0], [24.5, 427.0], [24.6, 427.0], [24.7, 427.0], [24.8, 427.0], [24.9, 427.0], [25.0, 429.0], [25.1, 429.0], [25.2, 429.0], [25.3, 429.0], [25.4, 429.0], [25.5, 429.0], [25.6, 429.0], [25.7, 429.0], [25.8, 429.0], [25.9, 429.0], [26.0, 429.0], [26.1, 429.0], [26.2, 429.0], [26.3, 429.0], [26.4, 429.0], [26.5, 429.0], [26.6, 429.0], [26.7, 429.0], [26.8, 429.0], [26.9, 429.0], [27.0, 436.0], [27.1, 436.0], [27.2, 436.0], [27.3, 436.0], [27.4, 436.0], [27.5, 436.0], [27.6, 436.0], [27.7, 436.0], [27.8, 436.0], [27.9, 436.0], [28.0, 439.0], [28.1, 439.0], [28.2, 439.0], [28.3, 439.0], [28.4, 439.0], [28.5, 439.0], [28.6, 439.0], [28.7, 439.0], [28.8, 439.0], [28.9, 439.0], [29.0, 445.0], [29.1, 445.0], [29.2, 445.0], [29.3, 445.0], [29.4, 445.0], [29.5, 445.0], [29.6, 445.0], [29.7, 445.0], [29.8, 445.0], [29.9, 445.0], [30.0, 448.0], [30.1, 448.0], [30.2, 448.0], [30.3, 448.0], [30.4, 448.0], [30.5, 448.0], [30.6, 448.0], [30.7, 448.0], [30.8, 448.0], [30.9, 448.0], [31.0, 448.0], [31.1, 448.0], [31.2, 448.0], [31.3, 448.0], [31.4, 448.0], [31.5, 448.0], [31.6, 448.0], [31.7, 448.0], [31.8, 448.0], [31.9, 448.0], [32.0, 448.0], [32.1, 448.0], [32.2, 448.0], [32.3, 448.0], [32.4, 448.0], [32.5, 448.0], [32.6, 448.0], [32.7, 448.0], [32.8, 448.0], [32.9, 448.0], [33.0, 450.0], [33.1, 450.0], [33.2, 450.0], [33.3, 450.0], [33.4, 450.0], [33.5, 450.0], [33.6, 450.0], [33.7, 450.0], [33.8, 450.0], [33.9, 450.0], [34.0, 450.0], [34.1, 450.0], [34.2, 450.0], [34.3, 450.0], [34.4, 450.0], [34.5, 450.0], [34.6, 450.0], [34.7, 450.0], [34.8, 450.0], [34.9, 450.0], [35.0, 457.0], [35.1, 457.0], [35.2, 457.0], [35.3, 457.0], [35.4, 457.0], [35.5, 457.0], [35.6, 457.0], [35.7, 457.0], [35.8, 457.0], [35.9, 457.0], [36.0, 458.0], [36.1, 458.0], [36.2, 458.0], [36.3, 458.0], [36.4, 458.0], [36.5, 458.0], [36.6, 458.0], [36.7, 458.0], [36.8, 458.0], [36.9, 458.0], [37.0, 459.0], [37.1, 459.0], [37.2, 459.0], [37.3, 459.0], [37.4, 459.0], [37.5, 459.0], [37.6, 459.0], [37.7, 459.0], [37.8, 459.0], [37.9, 459.0], [38.0, 459.0], [38.1, 459.0], [38.2, 459.0], [38.3, 459.0], [38.4, 459.0], [38.5, 459.0], [38.6, 459.0], [38.7, 459.0], [38.8, 459.0], [38.9, 459.0], [39.0, 463.0], [39.1, 463.0], [39.2, 463.0], [39.3, 463.0], [39.4, 463.0], [39.5, 463.0], [39.6, 463.0], [39.7, 463.0], [39.8, 463.0], [39.9, 463.0], [40.0, 464.0], [40.1, 464.0], [40.2, 464.0], [40.3, 464.0], [40.4, 464.0], [40.5, 464.0], [40.6, 464.0], [40.7, 464.0], [40.8, 464.0], [40.9, 464.0], [41.0, 464.0], [41.1, 464.0], [41.2, 464.0], [41.3, 464.0], [41.4, 464.0], [41.5, 464.0], [41.6, 464.0], [41.7, 464.0], [41.8, 464.0], [41.9, 464.0], [42.0, 468.0], [42.1, 468.0], [42.2, 468.0], [42.3, 468.0], [42.4, 468.0], [42.5, 468.0], [42.6, 468.0], [42.7, 468.0], [42.8, 468.0], [42.9, 468.0], [43.0, 470.0], [43.1, 470.0], [43.2, 470.0], [43.3, 470.0], [43.4, 470.0], [43.5, 470.0], [43.6, 470.0], [43.7, 470.0], [43.8, 470.0], [43.9, 470.0], [44.0, 473.0], [44.1, 473.0], [44.2, 473.0], [44.3, 473.0], [44.4, 473.0], [44.5, 473.0], [44.6, 473.0], [44.7, 473.0], [44.8, 473.0], [44.9, 473.0], [45.0, 473.0], [45.1, 473.0], [45.2, 473.0], [45.3, 473.0], [45.4, 473.0], [45.5, 473.0], [45.6, 473.0], [45.7, 473.0], [45.8, 473.0], [45.9, 473.0], [46.0, 475.0], [46.1, 475.0], [46.2, 475.0], [46.3, 475.0], [46.4, 475.0], [46.5, 475.0], [46.6, 475.0], [46.7, 475.0], [46.8, 475.0], [46.9, 475.0], [47.0, 478.0], [47.1, 478.0], [47.2, 478.0], [47.3, 478.0], [47.4, 478.0], [47.5, 478.0], [47.6, 478.0], [47.7, 478.0], [47.8, 478.0], [47.9, 478.0], [48.0, 478.0], [48.1, 478.0], [48.2, 478.0], [48.3, 478.0], [48.4, 478.0], [48.5, 478.0], [48.6, 478.0], [48.7, 478.0], [48.8, 478.0], [48.9, 478.0], [49.0, 481.0], [49.1, 481.0], [49.2, 481.0], [49.3, 481.0], [49.4, 481.0], [49.5, 481.0], [49.6, 481.0], [49.7, 481.0], [49.8, 481.0], [49.9, 481.0], [50.0, 481.0], [50.1, 481.0], [50.2, 481.0], [50.3, 481.0], [50.4, 481.0], [50.5, 481.0], [50.6, 481.0], [50.7, 481.0], [50.8, 481.0], [50.9, 481.0], [51.0, 481.0], [51.1, 481.0], [51.2, 481.0], [51.3, 481.0], [51.4, 481.0], [51.5, 481.0], [51.6, 481.0], [51.7, 481.0], [51.8, 481.0], [51.9, 481.0], [52.0, 486.0], [52.1, 486.0], [52.2, 486.0], [52.3, 486.0], [52.4, 486.0], [52.5, 486.0], [52.6, 486.0], [52.7, 486.0], [52.8, 486.0], [52.9, 486.0], [53.0, 486.0], [53.1, 486.0], [53.2, 486.0], [53.3, 486.0], [53.4, 486.0], [53.5, 486.0], [53.6, 486.0], [53.7, 486.0], [53.8, 486.0], [53.9, 486.0], [54.0, 488.0], [54.1, 488.0], [54.2, 488.0], [54.3, 488.0], [54.4, 488.0], [54.5, 488.0], [54.6, 488.0], [54.7, 488.0], [54.8, 488.0], [54.9, 488.0], [55.0, 489.0], [55.1, 489.0], [55.2, 489.0], [55.3, 489.0], [55.4, 489.0], [55.5, 489.0], [55.6, 489.0], [55.7, 489.0], [55.8, 489.0], [55.9, 489.0], [56.0, 490.0], [56.1, 490.0], [56.2, 490.0], [56.3, 490.0], [56.4, 490.0], [56.5, 490.0], [56.6, 490.0], [56.7, 490.0], [56.8, 490.0], [56.9, 490.0], [57.0, 491.0], [57.1, 491.0], [57.2, 491.0], [57.3, 491.0], [57.4, 491.0], [57.5, 491.0], [57.6, 491.0], [57.7, 491.0], [57.8, 491.0], [57.9, 491.0], [58.0, 493.0], [58.1, 493.0], [58.2, 493.0], [58.3, 493.0], [58.4, 493.0], [58.5, 493.0], [58.6, 493.0], [58.7, 493.0], [58.8, 493.0], [58.9, 493.0], [59.0, 494.0], [59.1, 494.0], [59.2, 494.0], [59.3, 494.0], [59.4, 494.0], [59.5, 494.0], [59.6, 494.0], [59.7, 494.0], [59.8, 494.0], [59.9, 494.0], [60.0, 495.0], [60.1, 495.0], [60.2, 495.0], [60.3, 495.0], [60.4, 495.0], [60.5, 495.0], [60.6, 495.0], [60.7, 495.0], [60.8, 495.0], [60.9, 495.0], [61.0, 498.0], [61.1, 498.0], [61.2, 498.0], [61.3, 498.0], [61.4, 498.0], [61.5, 498.0], [61.6, 498.0], [61.7, 498.0], [61.8, 498.0], [61.9, 498.0], [62.0, 499.0], [62.1, 499.0], [62.2, 499.0], [62.3, 499.0], [62.4, 499.0], [62.5, 499.0], [62.6, 499.0], [62.7, 499.0], [62.8, 499.0], [62.9, 499.0], [63.0, 500.0], [63.1, 500.0], [63.2, 500.0], [63.3, 500.0], [63.4, 500.0], [63.5, 500.0], [63.6, 500.0], [63.7, 500.0], [63.8, 500.0], [63.9, 500.0], [64.0, 501.0], [64.1, 501.0], [64.2, 501.0], [64.3, 501.0], [64.4, 501.0], [64.5, 501.0], [64.6, 501.0], [64.7, 501.0], [64.8, 501.0], [64.9, 501.0], [65.0, 508.0], [65.1, 508.0], [65.2, 508.0], [65.3, 508.0], [65.4, 508.0], [65.5, 508.0], [65.6, 508.0], [65.7, 508.0], [65.8, 508.0], [65.9, 508.0], [66.0, 510.0], [66.1, 510.0], [66.2, 510.0], [66.3, 510.0], [66.4, 510.0], [66.5, 510.0], [66.6, 510.0], [66.7, 510.0], [66.8, 510.0], [66.9, 510.0], [67.0, 513.0], [67.1, 513.0], [67.2, 513.0], [67.3, 513.0], [67.4, 513.0], [67.5, 513.0], [67.6, 513.0], [67.7, 513.0], [67.8, 513.0], [67.9, 513.0], [68.0, 514.0], [68.1, 514.0], [68.2, 514.0], [68.3, 514.0], [68.4, 514.0], [68.5, 514.0], [68.6, 514.0], [68.7, 514.0], [68.8, 514.0], [68.9, 514.0], [69.0, 515.0], [69.1, 515.0], [69.2, 515.0], [69.3, 515.0], [69.4, 515.0], [69.5, 515.0], [69.6, 515.0], [69.7, 515.0], [69.8, 515.0], [69.9, 515.0], [70.0, 516.0], [70.1, 516.0], [70.2, 516.0], [70.3, 516.0], [70.4, 516.0], [70.5, 516.0], [70.6, 516.0], [70.7, 516.0], [70.8, 516.0], [70.9, 516.0], [71.0, 517.0], [71.1, 517.0], [71.2, 517.0], [71.3, 517.0], [71.4, 517.0], [71.5, 517.0], [71.6, 517.0], [71.7, 517.0], [71.8, 517.0], [71.9, 517.0], [72.0, 518.0], [72.1, 518.0], [72.2, 518.0], [72.3, 518.0], [72.4, 518.0], [72.5, 518.0], [72.6, 518.0], [72.7, 518.0], [72.8, 518.0], [72.9, 518.0], [73.0, 518.0], [73.1, 518.0], [73.2, 518.0], [73.3, 518.0], [73.4, 518.0], [73.5, 518.0], [73.6, 518.0], [73.7, 518.0], [73.8, 518.0], [73.9, 518.0], [74.0, 519.0], [74.1, 519.0], [74.2, 519.0], [74.3, 519.0], [74.4, 519.0], [74.5, 519.0], [74.6, 519.0], [74.7, 519.0], [74.8, 519.0], [74.9, 519.0], [75.0, 524.0], [75.1, 524.0], [75.2, 524.0], [75.3, 524.0], [75.4, 524.0], [75.5, 524.0], [75.6, 524.0], [75.7, 524.0], [75.8, 524.0], [75.9, 524.0], [76.0, 525.0], [76.1, 525.0], [76.2, 525.0], [76.3, 525.0], [76.4, 525.0], [76.5, 525.0], [76.6, 525.0], [76.7, 525.0], [76.8, 525.0], [76.9, 525.0], [77.0, 529.0], [77.1, 529.0], [77.2, 529.0], [77.3, 529.0], [77.4, 529.0], [77.5, 529.0], [77.6, 529.0], [77.7, 529.0], [77.8, 529.0], [77.9, 529.0], [78.0, 530.0], [78.1, 530.0], [78.2, 530.0], [78.3, 530.0], [78.4, 530.0], [78.5, 530.0], [78.6, 530.0], [78.7, 530.0], [78.8, 530.0], [78.9, 530.0], [79.0, 546.0], [79.1, 546.0], [79.2, 546.0], [79.3, 546.0], [79.4, 546.0], [79.5, 546.0], [79.6, 546.0], [79.7, 546.0], [79.8, 546.0], [79.9, 546.0], [80.0, 547.0], [80.1, 547.0], [80.2, 547.0], [80.3, 547.0], [80.4, 547.0], [80.5, 547.0], [80.6, 547.0], [80.7, 547.0], [80.8, 547.0], [80.9, 547.0], [81.0, 555.0], [81.1, 555.0], [81.2, 555.0], [81.3, 555.0], [81.4, 555.0], [81.5, 555.0], [81.6, 555.0], [81.7, 555.0], [81.8, 555.0], [81.9, 555.0], [82.0, 556.0], [82.1, 556.0], [82.2, 556.0], [82.3, 556.0], [82.4, 556.0], [82.5, 556.0], [82.6, 556.0], [82.7, 556.0], [82.8, 556.0], [82.9, 556.0], [83.0, 557.0], [83.1, 557.0], [83.2, 557.0], [83.3, 557.0], [83.4, 557.0], [83.5, 557.0], [83.6, 557.0], [83.7, 557.0], [83.8, 557.0], [83.9, 557.0], [84.0, 558.0], [84.1, 558.0], [84.2, 558.0], [84.3, 558.0], [84.4, 558.0], [84.5, 558.0], [84.6, 558.0], [84.7, 558.0], [84.8, 558.0], [84.9, 558.0], [85.0, 565.0], [85.1, 565.0], [85.2, 565.0], [85.3, 565.0], [85.4, 565.0], [85.5, 565.0], [85.6, 565.0], [85.7, 565.0], [85.8, 565.0], [85.9, 565.0], [86.0, 566.0], [86.1, 566.0], [86.2, 566.0], [86.3, 566.0], [86.4, 566.0], [86.5, 566.0], [86.6, 566.0], [86.7, 566.0], [86.8, 566.0], [86.9, 566.0], [87.0, 566.0], [87.1, 566.0], [87.2, 566.0], [87.3, 566.0], [87.4, 566.0], [87.5, 566.0], [87.6, 566.0], [87.7, 566.0], [87.8, 566.0], [87.9, 566.0], [88.0, 572.0], [88.1, 572.0], [88.2, 572.0], [88.3, 572.0], [88.4, 572.0], [88.5, 572.0], [88.6, 572.0], [88.7, 572.0], [88.8, 572.0], [88.9, 572.0], [89.0, 576.0], [89.1, 576.0], [89.2, 576.0], [89.3, 576.0], [89.4, 576.0], [89.5, 576.0], [89.6, 576.0], [89.7, 576.0], [89.8, 576.0], [89.9, 576.0], [90.0, 590.0], [90.1, 590.0], [90.2, 590.0], [90.3, 590.0], [90.4, 590.0], [90.5, 590.0], [90.6, 590.0], [90.7, 590.0], [90.8, 590.0], [90.9, 590.0], [91.0, 600.0], [91.1, 600.0], [91.2, 600.0], [91.3, 600.0], [91.4, 600.0], [91.5, 600.0], [91.6, 600.0], [91.7, 600.0], [91.8, 600.0], [91.9, 600.0], [92.0, 617.0], [92.1, 617.0], [92.2, 617.0], [92.3, 617.0], [92.4, 617.0], [92.5, 617.0], [92.6, 617.0], [92.7, 617.0], [92.8, 617.0], [92.9, 617.0], [93.0, 620.0], [93.1, 620.0], [93.2, 620.0], [93.3, 620.0], [93.4, 620.0], [93.5, 620.0], [93.6, 620.0], [93.7, 620.0], [93.8, 620.0], [93.9, 620.0], [94.0, 623.0], [94.1, 623.0], [94.2, 623.0], [94.3, 623.0], [94.4, 623.0], [94.5, 623.0], [94.6, 623.0], [94.7, 623.0], [94.8, 623.0], [94.9, 623.0], [95.0, 629.0], [95.1, 629.0], [95.2, 629.0], [95.3, 629.0], [95.4, 629.0], [95.5, 629.0], [95.6, 629.0], [95.7, 629.0], [95.8, 629.0], [95.9, 629.0], [96.0, 631.0], [96.1, 631.0], [96.2, 631.0], [96.3, 631.0], [96.4, 631.0], [96.5, 631.0], [96.6, 631.0], [96.7, 631.0], [96.8, 631.0], [96.9, 631.0], [97.0, 642.0], [97.1, 642.0], [97.2, 642.0], [97.3, 642.0], [97.4, 642.0], [97.5, 642.0], [97.6, 642.0], [97.7, 642.0], [97.8, 642.0], [97.9, 642.0], [98.0, 674.0], [98.1, 674.0], [98.2, 674.0], [98.3, 674.0], [98.4, 674.0], [98.5, 674.0], [98.6, 674.0], [98.7, 674.0], [98.8, 674.0], [98.9, 674.0], [99.0, 723.0], [99.1, 723.0], [99.2, 723.0], [99.3, 723.0], [99.4, 723.0], [99.5, 723.0], [99.6, 723.0], [99.7, 723.0], [99.8, 723.0], [99.9, 723.0]], "isOverall": false, "label": "TC11", "isController": false}], "supportsControllersDiscrimination": true, "maxX": 100.0, "title": "Response Time Percentiles"}},
        getOptions: function() {
            return {
                series: {
                    points: { show: false }
                },
                legend: {
                    noColumns: 2,
                    show: true,
                    container: '#legendResponseTimePercentiles'
                },
                xaxis: {
                    tickDecimals: 1,
                    axisLabel: "Percentiles",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                yaxis: {
                    axisLabel: "Percentile value in ms",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20
                },
                grid: {
                    hoverable: true // IMPORTANT! this is needed for tooltip to
                                    // work
                },
                tooltip: true,
                tooltipOpts: {
                    content: "%s : %x.2 percentile was %y ms"
                },
                selection: { mode: "xy" },
            };
        },
        createGraph: function() {
            var data = this.data;
            var dataset = prepareData(data.result.series, $("#choicesResponseTimePercentiles"));
            var options = this.getOptions();
            prepareOptions(options, data);
            $.plot($("#flotResponseTimesPercentiles"), dataset, options);
            // setup overview
            $.plot($("#overviewResponseTimesPercentiles"), dataset, prepareOverviewOptions(options));
        }
};

/**
 * @param elementId Id of element where we display message
 */
function setEmptyGraph(elementId) {
    $(function() {
        $(elementId).text("No graph series with filter="+seriesFilter);
    });
}

// Response times percentiles
function refreshResponseTimePercentiles() {
    var infos = responseTimePercentilesInfos;
    prepareSeries(infos.data);
    if(infos.data.result.series.length == 0) {
        setEmptyGraph("#bodyResponseTimePercentiles");
        return;
    }
    if (isGraph($("#flotResponseTimesPercentiles"))){
        infos.createGraph();
    } else {
        var choiceContainer = $("#choicesResponseTimePercentiles");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        setGraphZoomable("#flotResponseTimesPercentiles", "#overviewResponseTimesPercentiles");
        $('#bodyResponseTimePercentiles .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
}

var responseTimeDistributionInfos = {
        data: {"result": {"minY": 1.0, "minX": 300.0, "maxY": 50.0, "series": [{"data": [[600.0, 8.0], [300.0, 13.0], [700.0, 1.0], [400.0, 50.0], [500.0, 28.0]], "isOverall": false, "label": "TC11", "isController": false}], "supportsControllersDiscrimination": true, "granularity": 100, "maxX": 700.0, "title": "Response Time Distribution"}},
        getOptions: function() {
            var granularity = this.data.result.granularity;
            return {
                legend: {
                    noColumns: 2,
                    show: true,
                    container: '#legendResponseTimeDistribution'
                },
                xaxis:{
                    axisLabel: "Response times in ms",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                yaxis: {
                    axisLabel: "Number of responses",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                bars : {
                    show: true,
                    barWidth: this.data.result.granularity
                },
                grid: {
                    hoverable: true // IMPORTANT! this is needed for tooltip to
                                    // work
                },
                tooltip: true,
                tooltipOpts: {
                    content: function(label, xval, yval, flotItem){
                        return yval + " responses for " + label + " were between " + xval + " and " + (xval + granularity) + " ms";
                    }
                }
            };
        },
        createGraph: function() {
            var data = this.data;
            var options = this.getOptions();
            prepareOptions(options, data);
            $.plot($("#flotResponseTimeDistribution"), prepareData(data.result.series, $("#choicesResponseTimeDistribution")), options);
        }

};

// Response time distribution
function refreshResponseTimeDistribution() {
    var infos = responseTimeDistributionInfos;
    prepareSeries(infos.data);
    if(infos.data.result.series.length == 0) {
        setEmptyGraph("#bodyResponseTimeDistribution");
        return;
    }
    if (isGraph($("#flotResponseTimeDistribution"))){
        infos.createGraph();
    }else{
        var choiceContainer = $("#choicesResponseTimeDistribution");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        $('#footerResponseTimeDistribution .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
};


var syntheticResponseTimeDistributionInfos = {
        data: {"result": {"minY": 36.0, "minX": 0.0, "ticks": [[0, "Requests having \nresponse time <= 500ms"], [1, "Requests having \nresponse time > 500ms and <= 1,500ms"], [2, "Requests having \nresponse time > 1,500ms"], [3, "Requests in error"]], "maxY": 64.0, "series": [{"data": [[0.0, 64.0]], "color": "#9ACD32", "isOverall": false, "label": "Requests having \nresponse time <= 500ms", "isController": false}, {"data": [[1.0, 36.0]], "color": "yellow", "isOverall": false, "label": "Requests having \nresponse time > 500ms and <= 1,500ms", "isController": false}, {"data": [], "color": "orange", "isOverall": false, "label": "Requests having \nresponse time > 1,500ms", "isController": false}, {"data": [], "color": "#FF6347", "isOverall": false, "label": "Requests in error", "isController": false}], "supportsControllersDiscrimination": false, "maxX": 1.0, "title": "Synthetic Response Times Distribution"}},
        getOptions: function() {
            return {
                legend: {
                    noColumns: 2,
                    show: true,
                    container: '#legendSyntheticResponseTimeDistribution'
                },
                xaxis:{
                    axisLabel: "Response times ranges",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                    tickLength:0,
                    min:-0.5,
                    max:3.5
                },
                yaxis: {
                    axisLabel: "Number of responses",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                bars : {
                    show: true,
                    align: "center",
                    barWidth: 0.25,
                    fill:.75
                },
                grid: {
                    hoverable: true // IMPORTANT! this is needed for tooltip to
                                    // work
                },
                tooltip: true,
                tooltipOpts: {
                    content: function(label, xval, yval, flotItem){
                        return yval + " " + label;
                    }
                }
            };
        },
        createGraph: function() {
            var data = this.data;
            var options = this.getOptions();
            prepareOptions(options, data);
            options.xaxis.ticks = data.result.ticks;
            $.plot($("#flotSyntheticResponseTimeDistribution"), prepareData(data.result.series, $("#choicesSyntheticResponseTimeDistribution")), options);
        }

};

// Response time distribution
function refreshSyntheticResponseTimeDistribution() {
    var infos = syntheticResponseTimeDistributionInfos;
    prepareSeries(infos.data, true);
    if (isGraph($("#flotSyntheticResponseTimeDistribution"))){
        infos.createGraph();
    }else{
        var choiceContainer = $("#choicesSyntheticResponseTimeDistribution");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        $('#footerSyntheticResponseTimeDistribution .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
};

var activeThreadsOverTimeInfos = {
        data: {"result": {"minY": 1.0, "minX": 1.79719272E12, "maxY": 1.0, "series": [{"data": [[1.79719272E12, 1.0], [1.79719278E12, 1.0]], "isOverall": false, "label": "One authenticated user", "isController": false}], "supportsControllersDiscrimination": false, "granularity": 60000, "maxX": 1.79719278E12, "title": "Active Threads Over Time"}},
        getOptions: function() {
            return {
                series: {
                    stack: true,
                    lines: {
                        show: true,
                        fill: true
                    },
                    points: {
                        show: true
                    }
                },
                xaxis: {
                    mode: "time",
                    timeformat: getTimeFormat(this.data.result.granularity),
                    axisLabel: getElapsedTimeLabel(this.data.result.granularity),
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                yaxis: {
                    axisLabel: "Number of active threads",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20
                },
                legend: {
                    noColumns: 6,
                    show: true,
                    container: '#legendActiveThreadsOverTime'
                },
                grid: {
                    hoverable: true // IMPORTANT! this is needed for tooltip to
                                    // work
                },
                selection: {
                    mode: 'xy'
                },
                tooltip: true,
                tooltipOpts: {
                    content: "%s : At %x there were %y active threads"
                }
            };
        },
        createGraph: function() {
            var data = this.data;
            var dataset = prepareData(data.result.series, $("#choicesActiveThreadsOverTime"));
            var options = this.getOptions();
            prepareOptions(options, data);
            $.plot($("#flotActiveThreadsOverTime"), dataset, options);
            // setup overview
            $.plot($("#overviewActiveThreadsOverTime"), dataset, prepareOverviewOptions(options));
        }
};

// Active Threads Over Time
function refreshActiveThreadsOverTime(fixTimestamps) {
    var infos = activeThreadsOverTimeInfos;
    prepareSeries(infos.data);
    if(fixTimestamps) {
        fixTimeStamps(infos.data.result.series, 28800000);
    }
    if(isGraph($("#flotActiveThreadsOverTime"))) {
        infos.createGraph();
    }else{
        var choiceContainer = $("#choicesActiveThreadsOverTime");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        setGraphZoomable("#flotActiveThreadsOverTime", "#overviewActiveThreadsOverTime");
        $('#footerActiveThreadsOverTime .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
};

var timeVsThreadsInfos = {
        data: {"result": {"minY": 482.1200000000001, "minX": 1.0, "maxY": 482.1200000000001, "series": [{"data": [[1.0, 482.1200000000001]], "isOverall": false, "label": "TC11", "isController": false}, {"data": [[1.0, 482.1200000000001]], "isOverall": false, "label": "TC11-Aggregated", "isController": false}], "supportsControllersDiscrimination": true, "maxX": 1.0, "title": "Time VS Threads"}},
        getOptions: function() {
            return {
                series: {
                    lines: {
                        show: true
                    },
                    points: {
                        show: true
                    }
                },
                xaxis: {
                    axisLabel: "Number of active threads",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                yaxis: {
                    axisLabel: "Average response times in ms",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20
                },
                legend: { noColumns: 2,show: true, container: '#legendTimeVsThreads' },
                selection: {
                    mode: 'xy'
                },
                grid: {
                    hoverable: true // IMPORTANT! this is needed for tooltip to work
                },
                tooltip: true,
                tooltipOpts: {
                    content: "%s: At %x.2 active threads, Average response time was %y.2 ms"
                }
            };
        },
        createGraph: function() {
            var data = this.data;
            var dataset = prepareData(data.result.series, $("#choicesTimeVsThreads"));
            var options = this.getOptions();
            prepareOptions(options, data);
            $.plot($("#flotTimesVsThreads"), dataset, options);
            // setup overview
            $.plot($("#overviewTimesVsThreads"), dataset, prepareOverviewOptions(options));
        }
};

// Time vs threads
function refreshTimeVsThreads(){
    var infos = timeVsThreadsInfos;
    prepareSeries(infos.data);
    if(infos.data.result.series.length == 0) {
        setEmptyGraph("#bodyTimeVsThreads");
        return;
    }
    if(isGraph($("#flotTimesVsThreads"))){
        infos.createGraph();
    }else{
        var choiceContainer = $("#choicesTimeVsThreads");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        setGraphZoomable("#flotTimesVsThreads", "#overviewTimesVsThreads");
        $('#footerTimeVsThreads .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
};

var bytesThroughputOverTimeInfos = {
        data : {"result": {"minY": 128.85, "minX": 1.79719272E12, "maxY": 29567.416666666668, "series": [{"data": [[1.79719272E12, 29567.416666666668], [1.79719278E12, 2924.25]], "isOverall": false, "label": "Bytes received per second", "isController": false}, {"data": [[1.79719272E12, 1302.8166666666666], [1.79719278E12, 128.85]], "isOverall": false, "label": "Bytes sent per second", "isController": false}], "supportsControllersDiscrimination": false, "granularity": 60000, "maxX": 1.79719278E12, "title": "Bytes Throughput Over Time"}},
        getOptions : function(){
            return {
                series: {
                    lines: {
                        show: true
                    },
                    points: {
                        show: true
                    }
                },
                xaxis: {
                    mode: "time",
                    timeformat: getTimeFormat(this.data.result.granularity),
                    axisLabel: getElapsedTimeLabel(this.data.result.granularity) ,
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                yaxis: {
                    axisLabel: "Bytes / sec",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                legend: {
                    noColumns: 2,
                    show: true,
                    container: '#legendBytesThroughputOverTime'
                },
                selection: {
                    mode: "xy"
                },
                grid: {
                    hoverable: true // IMPORTANT! this is needed for tooltip to
                                    // work
                },
                tooltip: true,
                tooltipOpts: {
                    content: "%s at %x was %y"
                }
            };
        },
        createGraph : function() {
            var data = this.data;
            var dataset = prepareData(data.result.series, $("#choicesBytesThroughputOverTime"));
            var options = this.getOptions();
            prepareOptions(options, data);
            $.plot($("#flotBytesThroughputOverTime"), dataset, options);
            // setup overview
            $.plot($("#overviewBytesThroughputOverTime"), dataset, prepareOverviewOptions(options));
        }
};

// Bytes throughput Over Time
function refreshBytesThroughputOverTime(fixTimestamps) {
    var infos = bytesThroughputOverTimeInfos;
    prepareSeries(infos.data);
    if(fixTimestamps) {
        fixTimeStamps(infos.data.result.series, 28800000);
    }
    if(isGraph($("#flotBytesThroughputOverTime"))){
        infos.createGraph();
    }else{
        var choiceContainer = $("#choicesBytesThroughputOverTime");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        setGraphZoomable("#flotBytesThroughputOverTime", "#overviewBytesThroughputOverTime");
        $('#footerBytesThroughputOverTime .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
}

var responseTimesOverTimeInfos = {
        data: {"result": {"minY": 389.22222222222223, "minX": 1.79719272E12, "maxY": 491.3076923076924, "series": [{"data": [[1.79719272E12, 491.3076923076924], [1.79719278E12, 389.22222222222223]], "isOverall": false, "label": "TC11", "isController": false}], "supportsControllersDiscrimination": true, "granularity": 60000, "maxX": 1.79719278E12, "title": "Response Time Over Time"}},
        getOptions: function(){
            return {
                series: {
                    lines: {
                        show: true
                    },
                    points: {
                        show: true
                    }
                },
                xaxis: {
                    mode: "time",
                    timeformat: getTimeFormat(this.data.result.granularity),
                    axisLabel: getElapsedTimeLabel(this.data.result.granularity),
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                yaxis: {
                    axisLabel: "Average response time in ms",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                legend: {
                    noColumns: 2,
                    show: true,
                    container: '#legendResponseTimesOverTime'
                },
                selection: {
                    mode: 'xy'
                },
                grid: {
                    hoverable: true // IMPORTANT! this is needed for tooltip to
                                    // work
                },
                tooltip: true,
                tooltipOpts: {
                    content: "%s : at %x Average response time was %y ms"
                }
            };
        },
        createGraph: function() {
            var data = this.data;
            var dataset = prepareData(data.result.series, $("#choicesResponseTimesOverTime"));
            var options = this.getOptions();
            prepareOptions(options, data);
            $.plot($("#flotResponseTimesOverTime"), dataset, options);
            // setup overview
            $.plot($("#overviewResponseTimesOverTime"), dataset, prepareOverviewOptions(options));
        }
};

// Response Times Over Time
function refreshResponseTimeOverTime(fixTimestamps) {
    var infos = responseTimesOverTimeInfos;
    prepareSeries(infos.data);
    if(infos.data.result.series.length == 0) {
        setEmptyGraph("#bodyResponseTimeOverTime");
        return;
    }
    if(fixTimestamps) {
        fixTimeStamps(infos.data.result.series, 28800000);
    }
    if(isGraph($("#flotResponseTimesOverTime"))){
        infos.createGraph();
    }else{
        var choiceContainer = $("#choicesResponseTimesOverTime");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        setGraphZoomable("#flotResponseTimesOverTime", "#overviewResponseTimesOverTime");
        $('#footerResponseTimesOverTime .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
};

var latenciesOverTimeInfos = {
        data: {"result": {"minY": 387.0, "minX": 1.79719272E12, "maxY": 488.5164835164834, "series": [{"data": [[1.79719272E12, 488.5164835164834], [1.79719278E12, 387.0]], "isOverall": false, "label": "TC11", "isController": false}], "supportsControllersDiscrimination": true, "granularity": 60000, "maxX": 1.79719278E12, "title": "Latencies Over Time"}},
        getOptions: function() {
            return {
                series: {
                    lines: {
                        show: true
                    },
                    points: {
                        show: true
                    }
                },
                xaxis: {
                    mode: "time",
                    timeformat: getTimeFormat(this.data.result.granularity),
                    axisLabel: getElapsedTimeLabel(this.data.result.granularity),
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                yaxis: {
                    axisLabel: "Average response latencies in ms",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                legend: {
                    noColumns: 2,
                    show: true,
                    container: '#legendLatenciesOverTime'
                },
                selection: {
                    mode: 'xy'
                },
                grid: {
                    hoverable: true // IMPORTANT! this is needed for tooltip to
                                    // work
                },
                tooltip: true,
                tooltipOpts: {
                    content: "%s : at %x Average latency was %y ms"
                }
            };
        },
        createGraph: function () {
            var data = this.data;
            var dataset = prepareData(data.result.series, $("#choicesLatenciesOverTime"));
            var options = this.getOptions();
            prepareOptions(options, data);
            $.plot($("#flotLatenciesOverTime"), dataset, options);
            // setup overview
            $.plot($("#overviewLatenciesOverTime"), dataset, prepareOverviewOptions(options));
        }
};

// Latencies Over Time
function refreshLatenciesOverTime(fixTimestamps) {
    var infos = latenciesOverTimeInfos;
    prepareSeries(infos.data);
    if(infos.data.result.series.length == 0) {
        setEmptyGraph("#bodyLatenciesOverTime");
        return;
    }
    if(fixTimestamps) {
        fixTimeStamps(infos.data.result.series, 28800000);
    }
    if(isGraph($("#flotLatenciesOverTime"))) {
        infos.createGraph();
    }else {
        var choiceContainer = $("#choicesLatenciesOverTime");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        setGraphZoomable("#flotLatenciesOverTime", "#overviewLatenciesOverTime");
        $('#footerLatenciesOverTime .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
};

var connectTimeOverTimeInfos = {
        data: {"result": {"minY": 1.1111111111111112, "minX": 1.79719272E12, "maxY": 1.4725274725274724, "series": [{"data": [[1.79719272E12, 1.4725274725274724], [1.79719278E12, 1.1111111111111112]], "isOverall": false, "label": "TC11", "isController": false}], "supportsControllersDiscrimination": true, "granularity": 60000, "maxX": 1.79719278E12, "title": "Connect Time Over Time"}},
        getOptions: function() {
            return {
                series: {
                    lines: {
                        show: true
                    },
                    points: {
                        show: true
                    }
                },
                xaxis: {
                    mode: "time",
                    timeformat: getTimeFormat(this.data.result.granularity),
                    axisLabel: getConnectTimeLabel(this.data.result.granularity),
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                yaxis: {
                    axisLabel: "Average Connect Time in ms",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                legend: {
                    noColumns: 2,
                    show: true,
                    container: '#legendConnectTimeOverTime'
                },
                selection: {
                    mode: 'xy'
                },
                grid: {
                    hoverable: true // IMPORTANT! this is needed for tooltip to
                                    // work
                },
                tooltip: true,
                tooltipOpts: {
                    content: "%s : at %x Average connect time was %y ms"
                }
            };
        },
        createGraph: function () {
            var data = this.data;
            var dataset = prepareData(data.result.series, $("#choicesConnectTimeOverTime"));
            var options = this.getOptions();
            prepareOptions(options, data);
            $.plot($("#flotConnectTimeOverTime"), dataset, options);
            // setup overview
            $.plot($("#overviewConnectTimeOverTime"), dataset, prepareOverviewOptions(options));
        }
};

// Connect Time Over Time
function refreshConnectTimeOverTime(fixTimestamps) {
    var infos = connectTimeOverTimeInfos;
    prepareSeries(infos.data);
    if(infos.data.result.series.length == 0) {
        setEmptyGraph("#bodyConnectTimeOverTime");
        return;
    }
    if(fixTimestamps) {
        fixTimeStamps(infos.data.result.series, 28800000);
    }
    if(isGraph($("#flotConnectTimeOverTime"))) {
        infos.createGraph();
    }else {
        var choiceContainer = $("#choicesConnectTimeOverTime");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        setGraphZoomable("#flotConnectTimeOverTime", "#overviewConnectTimeOverTime");
        $('#footerConnectTimeOverTime .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
};

var responseTimePercentilesOverTimeInfos = {
        data: {"result": {"minY": 318.0, "minX": 1.79719272E12, "maxY": 723.0, "series": [{"data": [[1.79719272E12, 723.0], [1.79719278E12, 475.0]], "isOverall": false, "label": "Max", "isController": false}, {"data": [[1.79719272E12, 330.0], [1.79719278E12, 318.0]], "isOverall": false, "label": "Min", "isController": false}, {"data": [[1.79719272E12, 598.0], [1.79719278E12, 475.0]], "isOverall": false, "label": "90th percentile", "isController": false}, {"data": [[1.79719272E12, 723.0], [1.79719278E12, 475.0]], "isOverall": false, "label": "99th percentile", "isController": false}, {"data": [[1.79719272E12, 488.0], [1.79719278E12, 408.0]], "isOverall": false, "label": "Median", "isController": false}, {"data": [[1.79719272E12, 629.8], [1.79719278E12, 475.0]], "isOverall": false, "label": "95th percentile", "isController": false}], "supportsControllersDiscrimination": false, "granularity": 60000, "maxX": 1.79719278E12, "title": "Response Time Percentiles Over Time (successful requests only)"}},
        getOptions: function() {
            return {
                series: {
                    lines: {
                        show: true,
                        fill: true
                    },
                    points: {
                        show: true
                    }
                },
                xaxis: {
                    mode: "time",
                    timeformat: getTimeFormat(this.data.result.granularity),
                    axisLabel: getElapsedTimeLabel(this.data.result.granularity),
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                yaxis: {
                    axisLabel: "Response Time in ms",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                legend: {
                    noColumns: 2,
                    show: true,
                    container: '#legendResponseTimePercentilesOverTime'
                },
                selection: {
                    mode: 'xy'
                },
                grid: {
                    hoverable: true // IMPORTANT! this is needed for tooltip to
                                    // work
                },
                tooltip: true,
                tooltipOpts: {
                    content: "%s : at %x Response time was %y ms"
                }
            };
        },
        createGraph: function () {
            var data = this.data;
            var dataset = prepareData(data.result.series, $("#choicesResponseTimePercentilesOverTime"));
            var options = this.getOptions();
            prepareOptions(options, data);
            $.plot($("#flotResponseTimePercentilesOverTime"), dataset, options);
            // setup overview
            $.plot($("#overviewResponseTimePercentilesOverTime"), dataset, prepareOverviewOptions(options));
        }
};

// Response Time Percentiles Over Time
function refreshResponseTimePercentilesOverTime(fixTimestamps) {
    var infos = responseTimePercentilesOverTimeInfos;
    prepareSeries(infos.data);
    if(fixTimestamps) {
        fixTimeStamps(infos.data.result.series, 28800000);
    }
    if(isGraph($("#flotResponseTimePercentilesOverTime"))) {
        infos.createGraph();
    }else {
        var choiceContainer = $("#choicesResponseTimePercentilesOverTime");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        setGraphZoomable("#flotResponseTimePercentilesOverTime", "#overviewResponseTimePercentilesOverTime");
        $('#footerResponseTimePercentilesOverTime .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
};


var responseTimeVsRequestInfos = {
    data: {"result": {"minY": 424.0, "minX": 1.0, "maxY": 510.0, "series": [{"data": [[1.0, 510.0], [2.0, 487.5], [3.0, 424.0]], "isOverall": false, "label": "Successes", "isController": false}], "supportsControllersDiscrimination": false, "granularity": 1000, "maxX": 3.0, "title": "Response Time Vs Request"}},
    getOptions: function() {
        return {
            series: {
                lines: {
                    show: false
                },
                points: {
                    show: true
                }
            },
            xaxis: {
                axisLabel: "Global number of requests per second",
                axisLabelUseCanvas: true,
                axisLabelFontSizePixels: 12,
                axisLabelFontFamily: 'Verdana, Arial',
                axisLabelPadding: 20,
            },
            yaxis: {
                axisLabel: "Median Response Time in ms",
                axisLabelUseCanvas: true,
                axisLabelFontSizePixels: 12,
                axisLabelFontFamily: 'Verdana, Arial',
                axisLabelPadding: 20,
            },
            legend: {
                noColumns: 2,
                show: true,
                container: '#legendResponseTimeVsRequest'
            },
            selection: {
                mode: 'xy'
            },
            grid: {
                hoverable: true // IMPORTANT! this is needed for tooltip to work
            },
            tooltip: true,
            tooltipOpts: {
                content: "%s : Median response time at %x req/s was %y ms"
            },
            colors: ["#9ACD32", "#FF6347"]
        };
    },
    createGraph: function () {
        var data = this.data;
        var dataset = prepareData(data.result.series, $("#choicesResponseTimeVsRequest"));
        var options = this.getOptions();
        prepareOptions(options, data);
        $.plot($("#flotResponseTimeVsRequest"), dataset, options);
        // setup overview
        $.plot($("#overviewResponseTimeVsRequest"), dataset, prepareOverviewOptions(options));

    }
};

// Response Time vs Request
function refreshResponseTimeVsRequest() {
    var infos = responseTimeVsRequestInfos;
    prepareSeries(infos.data);
    if (isGraph($("#flotResponseTimeVsRequest"))){
        infos.createGraph();
    }else{
        var choiceContainer = $("#choicesResponseTimeVsRequest");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        setGraphZoomable("#flotResponseTimeVsRequest", "#overviewResponseTimeVsRequest");
        $('#footerResponseRimeVsRequest .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
};


var latenciesVsRequestInfos = {
    data: {"result": {"minY": 422.0, "minX": 1.0, "maxY": 505.0, "series": [{"data": [[1.0, 505.0], [2.0, 484.5], [3.0, 422.0]], "isOverall": false, "label": "Successes", "isController": false}], "supportsControllersDiscrimination": false, "granularity": 1000, "maxX": 3.0, "title": "Latencies Vs Request"}},
    getOptions: function() {
        return{
            series: {
                lines: {
                    show: false
                },
                points: {
                    show: true
                }
            },
            xaxis: {
                axisLabel: "Global number of requests per second",
                axisLabelUseCanvas: true,
                axisLabelFontSizePixels: 12,
                axisLabelFontFamily: 'Verdana, Arial',
                axisLabelPadding: 20,
            },
            yaxis: {
                axisLabel: "Median Latency in ms",
                axisLabelUseCanvas: true,
                axisLabelFontSizePixels: 12,
                axisLabelFontFamily: 'Verdana, Arial',
                axisLabelPadding: 20,
            },
            legend: { noColumns: 2,show: true, container: '#legendLatencyVsRequest' },
            selection: {
                mode: 'xy'
            },
            grid: {
                hoverable: true // IMPORTANT! this is needed for tooltip to work
            },
            tooltip: true,
            tooltipOpts: {
                content: "%s : Median Latency time at %x req/s was %y ms"
            },
            colors: ["#9ACD32", "#FF6347"]
        };
    },
    createGraph: function () {
        var data = this.data;
        var dataset = prepareData(data.result.series, $("#choicesLatencyVsRequest"));
        var options = this.getOptions();
        prepareOptions(options, data);
        $.plot($("#flotLatenciesVsRequest"), dataset, options);
        // setup overview
        $.plot($("#overviewLatenciesVsRequest"), dataset, prepareOverviewOptions(options));
    }
};

// Latencies vs Request
function refreshLatenciesVsRequest() {
        var infos = latenciesVsRequestInfos;
        prepareSeries(infos.data);
        if(isGraph($("#flotLatenciesVsRequest"))){
            infos.createGraph();
        }else{
            var choiceContainer = $("#choicesLatencyVsRequest");
            createLegend(choiceContainer, infos);
            infos.createGraph();
            setGraphZoomable("#flotLatenciesVsRequest", "#overviewLatenciesVsRequest");
            $('#footerLatenciesVsRequest .legendColorBox > div').each(function(i){
                $(this).clone().prependTo(choiceContainer.find("li").eq(i));
            });
        }
};

var hitsPerSecondInfos = {
        data: {"result": {"minY": 0.13333333333333333, "minX": 1.79719272E12, "maxY": 1.5333333333333334, "series": [{"data": [[1.79719272E12, 1.5333333333333334], [1.79719278E12, 0.13333333333333333]], "isOverall": false, "label": "hitsPerSecond", "isController": false}], "supportsControllersDiscrimination": false, "granularity": 60000, "maxX": 1.79719278E12, "title": "Hits Per Second"}},
        getOptions: function() {
            return {
                series: {
                    lines: {
                        show: true
                    },
                    points: {
                        show: true
                    }
                },
                xaxis: {
                    mode: "time",
                    timeformat: getTimeFormat(this.data.result.granularity),
                    axisLabel: getElapsedTimeLabel(this.data.result.granularity),
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                yaxis: {
                    axisLabel: "Number of hits / sec",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20
                },
                legend: {
                    noColumns: 2,
                    show: true,
                    container: "#legendHitsPerSecond"
                },
                selection: {
                    mode : 'xy'
                },
                grid: {
                    hoverable: true // IMPORTANT! this is needed for tooltip to
                                    // work
                },
                tooltip: true,
                tooltipOpts: {
                    content: "%s at %x was %y.2 hits/sec"
                }
            };
        },
        createGraph: function createGraph() {
            var data = this.data;
            var dataset = prepareData(data.result.series, $("#choicesHitsPerSecond"));
            var options = this.getOptions();
            prepareOptions(options, data);
            $.plot($("#flotHitsPerSecond"), dataset, options);
            // setup overview
            $.plot($("#overviewHitsPerSecond"), dataset, prepareOverviewOptions(options));
        }
};

// Hits per second
function refreshHitsPerSecond(fixTimestamps) {
    var infos = hitsPerSecondInfos;
    prepareSeries(infos.data);
    if(fixTimestamps) {
        fixTimeStamps(infos.data.result.series, 28800000);
    }
    if (isGraph($("#flotHitsPerSecond"))){
        infos.createGraph();
    }else{
        var choiceContainer = $("#choicesHitsPerSecond");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        setGraphZoomable("#flotHitsPerSecond", "#overviewHitsPerSecond");
        $('#footerHitsPerSecond .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
}

var codesPerSecondInfos = {
        data: {"result": {"minY": 0.15, "minX": 1.79719272E12, "maxY": 1.5166666666666666, "series": [{"data": [[1.79719272E12, 1.5166666666666666], [1.79719278E12, 0.15]], "isOverall": false, "label": "200", "isController": false}], "supportsControllersDiscrimination": false, "granularity": 60000, "maxX": 1.79719278E12, "title": "Codes Per Second"}},
        getOptions: function(){
            return {
                series: {
                    lines: {
                        show: true
                    },
                    points: {
                        show: true
                    }
                },
                xaxis: {
                    mode: "time",
                    timeformat: getTimeFormat(this.data.result.granularity),
                    axisLabel: getElapsedTimeLabel(this.data.result.granularity),
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                yaxis: {
                    axisLabel: "Number of responses / sec",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                legend: {
                    noColumns: 2,
                    show: true,
                    container: "#legendCodesPerSecond"
                },
                selection: {
                    mode: 'xy'
                },
                grid: {
                    hoverable: true // IMPORTANT! this is needed for tooltip to
                                    // work
                },
                tooltip: true,
                tooltipOpts: {
                    content: "Number of Response Codes %s at %x was %y.2 responses / sec"
                }
            };
        },
    createGraph: function() {
        var data = this.data;
        var dataset = prepareData(data.result.series, $("#choicesCodesPerSecond"));
        var options = this.getOptions();
        prepareOptions(options, data);
        $.plot($("#flotCodesPerSecond"), dataset, options);
        // setup overview
        $.plot($("#overviewCodesPerSecond"), dataset, prepareOverviewOptions(options));
    }
};

// Codes per second
function refreshCodesPerSecond(fixTimestamps) {
    var infos = codesPerSecondInfos;
    prepareSeries(infos.data);
    if(fixTimestamps) {
        fixTimeStamps(infos.data.result.series, 28800000);
    }
    if(isGraph($("#flotCodesPerSecond"))){
        infos.createGraph();
    }else{
        var choiceContainer = $("#choicesCodesPerSecond");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        setGraphZoomable("#flotCodesPerSecond", "#overviewCodesPerSecond");
        $('#footerCodesPerSecond .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
};

var transactionsPerSecondInfos = {
        data: {"result": {"minY": 0.15, "minX": 1.79719272E12, "maxY": 1.5166666666666666, "series": [{"data": [[1.79719272E12, 1.5166666666666666], [1.79719278E12, 0.15]], "isOverall": false, "label": "TC11-success", "isController": false}], "supportsControllersDiscrimination": true, "granularity": 60000, "maxX": 1.79719278E12, "title": "Transactions Per Second"}},
        getOptions: function(){
            return {
                series: {
                    lines: {
                        show: true
                    },
                    points: {
                        show: true
                    }
                },
                xaxis: {
                    mode: "time",
                    timeformat: getTimeFormat(this.data.result.granularity),
                    axisLabel: getElapsedTimeLabel(this.data.result.granularity),
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                yaxis: {
                    axisLabel: "Number of transactions / sec",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20
                },
                legend: {
                    noColumns: 2,
                    show: true,
                    container: "#legendTransactionsPerSecond"
                },
                selection: {
                    mode: 'xy'
                },
                grid: {
                    hoverable: true // IMPORTANT! this is needed for tooltip to
                                    // work
                },
                tooltip: true,
                tooltipOpts: {
                    content: "%s at %x was %y transactions / sec"
                }
            };
        },
    createGraph: function () {
        var data = this.data;
        var dataset = prepareData(data.result.series, $("#choicesTransactionsPerSecond"));
        var options = this.getOptions();
        prepareOptions(options, data);
        $.plot($("#flotTransactionsPerSecond"), dataset, options);
        // setup overview
        $.plot($("#overviewTransactionsPerSecond"), dataset, prepareOverviewOptions(options));
    }
};

// Transactions per second
function refreshTransactionsPerSecond(fixTimestamps) {
    var infos = transactionsPerSecondInfos;
    prepareSeries(infos.data);
    if(infos.data.result.series.length == 0) {
        setEmptyGraph("#bodyTransactionsPerSecond");
        return;
    }
    if(fixTimestamps) {
        fixTimeStamps(infos.data.result.series, 28800000);
    }
    if(isGraph($("#flotTransactionsPerSecond"))){
        infos.createGraph();
    }else{
        var choiceContainer = $("#choicesTransactionsPerSecond");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        setGraphZoomable("#flotTransactionsPerSecond", "#overviewTransactionsPerSecond");
        $('#footerTransactionsPerSecond .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
};

var totalTPSInfos = {
        data: {"result": {"minY": 0.15, "minX": 1.79719272E12, "maxY": 1.5166666666666666, "series": [{"data": [[1.79719272E12, 1.5166666666666666], [1.79719278E12, 0.15]], "isOverall": false, "label": "Transaction-success", "isController": false}, {"data": [], "isOverall": false, "label": "Transaction-failure", "isController": false}], "supportsControllersDiscrimination": true, "granularity": 60000, "maxX": 1.79719278E12, "title": "Total Transactions Per Second"}},
        getOptions: function(){
            return {
                series: {
                    lines: {
                        show: true
                    },
                    points: {
                        show: true
                    }
                },
                xaxis: {
                    mode: "time",
                    timeformat: getTimeFormat(this.data.result.granularity),
                    axisLabel: getElapsedTimeLabel(this.data.result.granularity),
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20,
                },
                yaxis: {
                    axisLabel: "Number of transactions / sec",
                    axisLabelUseCanvas: true,
                    axisLabelFontSizePixels: 12,
                    axisLabelFontFamily: 'Verdana, Arial',
                    axisLabelPadding: 20
                },
                legend: {
                    noColumns: 2,
                    show: true,
                    container: "#legendTotalTPS"
                },
                selection: {
                    mode: 'xy'
                },
                grid: {
                    hoverable: true // IMPORTANT! this is needed for tooltip to
                                    // work
                },
                tooltip: true,
                tooltipOpts: {
                    content: "%s at %x was %y transactions / sec"
                },
                colors: ["#9ACD32", "#FF6347"]
            };
        },
    createGraph: function () {
        var data = this.data;
        var dataset = prepareData(data.result.series, $("#choicesTotalTPS"));
        var options = this.getOptions();
        prepareOptions(options, data);
        $.plot($("#flotTotalTPS"), dataset, options);
        // setup overview
        $.plot($("#overviewTotalTPS"), dataset, prepareOverviewOptions(options));
    }
};

// Total Transactions per second
function refreshTotalTPS(fixTimestamps) {
    var infos = totalTPSInfos;
    // We want to ignore seriesFilter
    prepareSeries(infos.data, false, true);
    if(fixTimestamps) {
        fixTimeStamps(infos.data.result.series, 28800000);
    }
    if(isGraph($("#flotTotalTPS"))){
        infos.createGraph();
    }else{
        var choiceContainer = $("#choicesTotalTPS");
        createLegend(choiceContainer, infos);
        infos.createGraph();
        setGraphZoomable("#flotTotalTPS", "#overviewTotalTPS");
        $('#footerTotalTPS .legendColorBox > div').each(function(i){
            $(this).clone().prependTo(choiceContainer.find("li").eq(i));
        });
    }
};

// Collapse the graph matching the specified DOM element depending the collapsed
// status
function collapse(elem, collapsed){
    if(collapsed){
        $(elem).parent().find(".fa-chevron-up").removeClass("fa-chevron-up").addClass("fa-chevron-down");
    } else {
        $(elem).parent().find(".fa-chevron-down").removeClass("fa-chevron-down").addClass("fa-chevron-up");
        if (elem.id == "bodyBytesThroughputOverTime") {
            if (isGraph($(elem).find('.flot-chart-content')) == false) {
                refreshBytesThroughputOverTime(true);
            }
            document.location.href="#bytesThroughputOverTime";
        } else if (elem.id == "bodyLatenciesOverTime") {
            if (isGraph($(elem).find('.flot-chart-content')) == false) {
                refreshLatenciesOverTime(true);
            }
            document.location.href="#latenciesOverTime";
        } else if (elem.id == "bodyCustomGraph") {
            if (isGraph($(elem).find('.flot-chart-content')) == false) {
                refreshCustomGraph(true);
            }
            document.location.href="#responseCustomGraph";
        } else if (elem.id == "bodyConnectTimeOverTime") {
            if (isGraph($(elem).find('.flot-chart-content')) == false) {
                refreshConnectTimeOverTime(true);
            }
            document.location.href="#connectTimeOverTime";
        } else if (elem.id == "bodyResponseTimePercentilesOverTime") {
            if (isGraph($(elem).find('.flot-chart-content')) == false) {
                refreshResponseTimePercentilesOverTime(true);
            }
            document.location.href="#responseTimePercentilesOverTime";
        } else if (elem.id == "bodyResponseTimeDistribution") {
            if (isGraph($(elem).find('.flot-chart-content')) == false) {
                refreshResponseTimeDistribution();
            }
            document.location.href="#responseTimeDistribution" ;
        } else if (elem.id == "bodySyntheticResponseTimeDistribution") {
            if (isGraph($(elem).find('.flot-chart-content')) == false) {
                refreshSyntheticResponseTimeDistribution();
            }
            document.location.href="#syntheticResponseTimeDistribution" ;
        } else if (elem.id == "bodyActiveThreadsOverTime") {
            if (isGraph($(elem).find('.flot-chart-content')) == false) {
                refreshActiveThreadsOverTime(true);
            }
            document.location.href="#activeThreadsOverTime";
        } else if (elem.id == "bodyTimeVsThreads") {
            if (isGraph($(elem).find('.flot-chart-content')) == false) {
                refreshTimeVsThreads();
            }
            document.location.href="#timeVsThreads" ;
        } else if (elem.id == "bodyCodesPerSecond") {
            if (isGraph($(elem).find('.flot-chart-content')) == false) {
                refreshCodesPerSecond(true);
            }
            document.location.href="#codesPerSecond";
        } else if (elem.id == "bodyTransactionsPerSecond") {
            if (isGraph($(elem).find('.flot-chart-content')) == false) {
                refreshTransactionsPerSecond(true);
            }
            document.location.href="#transactionsPerSecond";
        } else if (elem.id == "bodyTotalTPS") {
            if (isGraph($(elem).find('.flot-chart-content')) == false) {
                refreshTotalTPS(true);
            }
            document.location.href="#totalTPS";
        } else if (elem.id == "bodyResponseTimeVsRequest") {
            if (isGraph($(elem).find('.flot-chart-content')) == false) {
                refreshResponseTimeVsRequest();
            }
            document.location.href="#responseTimeVsRequest";
        } else if (elem.id == "bodyLatenciesVsRequest") {
            if (isGraph($(elem).find('.flot-chart-content')) == false) {
                refreshLatenciesVsRequest();
            }
            document.location.href="#latencyVsRequest";
        }
    }
}

/*
 * Activates or deactivates all series of the specified graph (represented by id parameter)
 * depending on checked argument.
 */
function toggleAll(id, checked){
    var placeholder = document.getElementById(id);

    var cases = $(placeholder).find(':checkbox');
    cases.prop('checked', checked);
    $(cases).parent().children().children().toggleClass("legend-disabled", !checked);

    var choiceContainer;
    if ( id == "choicesBytesThroughputOverTime"){
        choiceContainer = $("#choicesBytesThroughputOverTime");
        refreshBytesThroughputOverTime(false);
    } else if(id == "choicesResponseTimesOverTime"){
        choiceContainer = $("#choicesResponseTimesOverTime");
        refreshResponseTimeOverTime(false);
    }else if(id == "choicesResponseCustomGraph"){
        choiceContainer = $("#choicesResponseCustomGraph");
        refreshCustomGraph(false);
    } else if ( id == "choicesLatenciesOverTime"){
        choiceContainer = $("#choicesLatenciesOverTime");
        refreshLatenciesOverTime(false);
    } else if ( id == "choicesConnectTimeOverTime"){
        choiceContainer = $("#choicesConnectTimeOverTime");
        refreshConnectTimeOverTime(false);
    } else if ( id == "choicesResponseTimePercentilesOverTime"){
        choiceContainer = $("#choicesResponseTimePercentilesOverTime");
        refreshResponseTimePercentilesOverTime(false);
    } else if ( id == "choicesResponseTimePercentiles"){
        choiceContainer = $("#choicesResponseTimePercentiles");
        refreshResponseTimePercentiles();
    } else if(id == "choicesActiveThreadsOverTime"){
        choiceContainer = $("#choicesActiveThreadsOverTime");
        refreshActiveThreadsOverTime(false);
    } else if ( id == "choicesTimeVsThreads"){
        choiceContainer = $("#choicesTimeVsThreads");
        refreshTimeVsThreads();
    } else if ( id == "choicesSyntheticResponseTimeDistribution"){
        choiceContainer = $("#choicesSyntheticResponseTimeDistribution");
        refreshSyntheticResponseTimeDistribution();
    } else if ( id == "choicesResponseTimeDistribution"){
        choiceContainer = $("#choicesResponseTimeDistribution");
        refreshResponseTimeDistribution();
    } else if ( id == "choicesHitsPerSecond"){
        choiceContainer = $("#choicesHitsPerSecond");
        refreshHitsPerSecond(false);
    } else if(id == "choicesCodesPerSecond"){
        choiceContainer = $("#choicesCodesPerSecond");
        refreshCodesPerSecond(false);
    } else if ( id == "choicesTransactionsPerSecond"){
        choiceContainer = $("#choicesTransactionsPerSecond");
        refreshTransactionsPerSecond(false);
    } else if ( id == "choicesTotalTPS"){
        choiceContainer = $("#choicesTotalTPS");
        refreshTotalTPS(false);
    } else if ( id == "choicesResponseTimeVsRequest"){
        choiceContainer = $("#choicesResponseTimeVsRequest");
        refreshResponseTimeVsRequest();
    } else if ( id == "choicesLatencyVsRequest"){
        choiceContainer = $("#choicesLatencyVsRequest");
        refreshLatenciesVsRequest();
    }
    var color = checked ? "black" : "#818181";
    if(choiceContainer != null) {
        choiceContainer.find("label").each(function(){
            this.style.color = color;
        });
    }
}

